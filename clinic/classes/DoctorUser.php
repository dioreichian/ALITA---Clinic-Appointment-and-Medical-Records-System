<?php
declare(strict_types=1);

/**
 * Class DoctorUser
 * Role: Doctor (linked one-to-one with doctors.doctor_id).
 */
class DoctorUser extends User
{
    private int $doctorId;
    private string $doctorFullName;

    public function __construct(array $data = [])
    {
        parent::__construct($data);
        $this->doctorId = (int) ($data['doctor_id'] ?? 0);
        if ($this->doctorId <= 0) {
            throw new InvalidArgumentException('Doctor account must be linked to a valid doctor record.');
        }
        $first = trim((string) ($data['doc_first_name'] ?? ''));
        $last  = trim((string) ($data['doc_last_name'] ?? ''));
        $this->doctorFullName = ($first !== '' || $last !== '')
            ? 'Dr. ' . trim($first . ' ' . $last)
            : 'Dr. ' . $this->username;
    }

    public function getRole(): string
    {
        return 'Doctor';
    }

    public function getDoctorId(): int
    {
        return $this->doctorId;
    }

    public function getDisplayName(): string
    {
        return $this->doctorFullName;
    }

    /**
     * Polymorphic permission check: Doctor accesses own schedule, waiting list, consultations & medical profiles.
     */
    public function can(string $action): bool
    {
        return in_array($action, [
            'view_own_schedule',
            'set_own_unavailable_today',
            'manage_consultations',
            'manage_medical_profiles',
            'view_medical_history',
            'change_own_password',
        ], true);
    }
}
