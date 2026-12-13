<?php
declare(strict_types=1);

class StaffUser extends User {
    private bool $canViewAllMedicalRecords = false;

    public function __construct(array $data = []){
        parent::__construct($data);
        $this->setDisplayName((string) ($data['display_name'] ?? 'ALITA Staff'));
        $this->canViewAllMedicalRecords = (bool) ($data['can_view_all_medical_records'] ?? false);
    }

    public function getRole(): string {
        return 'Staff';
    }

    public function getDisplayName(): string {
        return $this->displayName !== '' ? $this->displayName : $this->username;
    }


    public function canViewAllMedicalRecords(): bool {
        return $this->canViewAllMedicalRecords;
    }

    /**
     * Staff permissions include clinical history only when an Admin explicitly grants it.
     */
    public function can(string $action): bool   {
        if ($action === 'view_all_medical_records') {
            return $this->canViewAllMedicalRecords;
        }

        return in_array($action, [
            'view_dashboard',
            'manage_patients',
            'manage_doctors',
            'manage_schedules',
            'manage_services',
            'book_appointments',
            'manage_visit_flow',
            'manage_receipts',
            'view_followups',
            'change_own_password',
        ], true);
    }
}
