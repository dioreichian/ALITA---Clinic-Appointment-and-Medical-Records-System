<?php
declare(strict_types=1);

/**
 * Class Receipt
 * Manages snapshot payment receipts .
 */
class Receipt
{
    public static function findAll(?string $statusFilter = null): array
    {
        $db = Database::getInstance();
        $sql = "SELECT r.*, a.appt_date, a.start_time, a.status AS appointment_status, a.doctor_id, a.service_id,
                       CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                       COALESCE(u.display_name, u.username) AS received_by_name
                FROM receipts r
                INNER JOIN appointments a ON a.appointment_id = r.appointment_id
                INNER JOIN patients p ON p.patient_id = a.patient_id
                LEFT JOIN users u ON u.user_id = r.received_by
                WHERE 1=1";
        $params = [];
        if ($statusFilter && in_array($statusFilter, ['Unpaid', 'Paid', 'Void'], true)) {
            $sql .= ' AND r.payment_status = ?';
            $params[] = $statusFilter;
        }
        $sql .= ' ORDER BY a.appt_date DESC, a.start_time DESC, r.receipt_id DESC';
        return $db->fetchAll($sql, $params);
    }

    public static function findById(int $receiptId): ?array
    {
        $db = Database::getInstance();
        return $db->fetchOne(
            "SELECT r.*, a.appt_date, a.start_time, a.status AS appointment_status, a.doctor_id, a.service_id,
                    CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no AS patient_contact,
                    COALESCE(u.display_name, u.username) AS received_by_name
             FROM receipts r
             INNER JOIN appointments a ON a.appointment_id = r.appointment_id
             INNER JOIN patients p ON p.patient_id = a.patient_id
             LEFT JOIN users u ON u.user_id = r.received_by
             WHERE r.receipt_id = ?",
            [$receiptId]
        );
    }

    /**
     * Staff mark receipt Paid only after appointment is Completed.
     */
    public static function markPaid(int $receiptId, int $staffUserId): void
    {
        $receipt = self::findById($receiptId);
        if (!$receipt) {
            throw new InvalidArgumentException('Receipt not found.');
        }
        if ($receipt['payment_status'] !== 'Unpaid') {
            throw new InvalidTransitionException('Only Unpaid receipts can be marked Paid (BR-26).');
        }
        if ($receipt['appointment_status'] !== AppointmentStatus::Completed->value) {
            throw new InvalidTransitionException('Receipt can only be marked Paid after the consultation is Completed (BR-24).');
        }

        $db = Database::getInstance();
        $db->execute(
            'UPDATE receipts SET payment_status = ?, received_by = ?, paid_at = NOW() WHERE receipt_id = ?',
            ['Paid', $staffUserId, $receiptId]
        );

        AuditLog::record(
            $staffUserId,
            'RECEIPT_PAID',
            'Receipt',
            $receiptId,
            sprintf('Marked receipt %s Paid (₱%.2f) for %s', $receipt['receipt_no'], (float) $receipt['fee'], $receipt['patient_name'])
        );
    }

    /**
     * While a receipt is Unpaid, Staff can change its service;
     * receipt copies the new service name and current price, and logs the change.
     */
    public static function changeService(int $receiptId, int $newServiceId, int $staffUserId): void
    {
        $receipt = self::findById($receiptId);
        if (!$receipt) {
            throw new InvalidArgumentException('Receipt not found.');
        }
        if ($receipt['payment_status'] !== 'Unpaid') {
            throw new InvalidTransitionException('Service can only be changed while the receipt is Unpaid (BR-26, BR-28).');
        }

        $doctor = Doctor::findById((int) $receipt['doctor_id']);
        $service = Service::findById($newServiceId);
        if (!$doctor || !$service || !$service->isActive()) {
            throw new InvalidArgumentException('Invalid service selected.');
        }
        if (!$doctor->offersService($newServiceId)) {
            throw new InvalidArgumentException($doctor->getDoctorTitle() . ' does not offer ' . $service->getName() . ' (BR-15).');
        }

        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $db->execute(
                'UPDATE appointments SET service_id = ? WHERE appointment_id = ?',
                [$newServiceId, (int) $receipt['appointment_id']]
            );
            $db->execute(
                'UPDATE receipts SET service_name = ?, fee = ? WHERE receipt_id = ?',
                [$service->getName(), $service->getPrice(), $receiptId]
            );
            $db->commit();

            AuditLog::record(
                $staffUserId,
                'RECEIPT_SERVICE_CHANGED',
                'Receipt',
                $receiptId,
                sprintf(
                    'Changed %s service from %s (₱%.2f) to %s (₱%.2f)',
                    $receipt['receipt_no'],
                    $receipt['service_name'],
                    (float) $receipt['fee'],
                    $service->getName(),
                    $service->getPrice()
                )
            );
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
