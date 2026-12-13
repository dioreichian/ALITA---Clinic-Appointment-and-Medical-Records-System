ALTER TABLE users
    ADD COLUMN can_view_all_medical_records TINYINT(1) NOT NULL DEFAULT 0
    AFTER display_name;
