# ==============================================================================
# Arkanin Management System - PostgreSQL Execution Script (Sprint Updates)
# Covers migrations:
#   - 2026_12_07_000001_upgrade_mentor_schedules_for_available_time
#   - 2026_12_07_000002_create_schedule_components_and_evaluations_tables
#   - 2026_12_07_000003_create_program_external_links_table
#   - 2026_12_07_000004_create_certificate_templates_and_upgrade_certificates
#   - 2026_12_07_000005_align_warm_monochrome_default_palette
#
# Target: PostgreSQL (Aiven / Local PgSQL)
# Safe & Idempotent: Can be executed directly in DBeaver, pgAdmin, or psql.
# ==============================================================================

BEGIN;

-- ------------------------------------------------------------------------------
-- 1. 2026_12_07_000001_upgrade_mentor_schedules_for_available_time
-- ------------------------------------------------------------------------------
ALTER TABLE mentor_schedules
    ADD COLUMN IF NOT EXISTS branch_id BIGINT NULL REFERENCES branches(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS physical_room_id BIGINT NULL REFERENCES physical_rooms(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS learning_topic VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS slot_status VARCHAR(30) NOT NULL DEFAULT 'available',
    ADD COLUMN IF NOT EXISTS duration_minutes INTEGER NOT NULL DEFAULT 60,
    ADD COLUMN IF NOT EXISTS row_status SMALLINT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_mentor_schedules_slot_window ON mentor_schedules (mentor_id, slot_status, start_time);
CREATE INDEX IF NOT EXISTS idx_mentor_schedules_branch_slot ON mentor_schedules (branch_id, slot_status);
CREATE INDEX IF NOT EXISTS idx_mentor_schedules_status_created ON mentor_schedules (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_mentor_schedules_creator ON mentor_schedules (created_by);
CREATE INDEX IF NOT EXISTS idx_mentor_schedules_editor ON mentor_schedules (updated_by);

-- ------------------------------------------------------------------------------
-- 2. 2026_12_07_000002_create_schedule_components_and_evaluations_tables
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS program_session_definitions (
    id BIGSERIAL PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    session_mode VARCHAR(30) NOT NULL DEFAULT 'offline_onsite',
    duration_minutes INTEGER NOT NULL DEFAULT 60,
    total_meetings INTEGER NOT NULL DEFAULT 4,
    min_attendance_percentage NUMERIC(5,2) NOT NULL DEFAULT 80.00,
    reschedule_deadline_hours INTEGER NOT NULL DEFAULT 24,
    max_reschedule_count INTEGER NOT NULL DEFAULT 1,
    allow_dynamic_qr BOOLEAN NOT NULL DEFAULT TRUE,
    allow_pin_checkin BOOLEAN NOT NULL DEFAULT TRUE,
    row_status SMALLINT NOT NULL DEFAULT 1,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE INDEX IF NOT EXISTS idx_program_session_def_status ON program_session_definitions (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_program_session_def_creator ON program_session_definitions (created_by);
CREATE INDEX IF NOT EXISTS idx_program_session_def_editor ON program_session_definitions (updated_by);

CREATE TABLE IF NOT EXISTS scheduled_class_sessions (
    id BIGSERIAL PRIMARY KEY,
    session_definition_id BIGINT NULL REFERENCES program_session_definitions(id) ON DELETE SET NULL,
    program_id BIGINT NULL REFERENCES programs(id) ON DELETE CASCADE,
    batch_id BIGINT NULL,
    branch_id BIGINT NULL REFERENCES branches(id) ON DELETE SET NULL,
    physical_room_id BIGINT NULL REFERENCES physical_rooms(id) ON DELETE SET NULL,
    mentor_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    mentor_schedule_id BIGINT NULL REFERENCES mentor_schedules(id) ON DELETE SET NULL,
    title VARCHAR(255) NOT NULL,
    meeting_number INTEGER NOT NULL DEFAULT 1,
    scheduled_start TIMESTAMPTZ NOT NULL,
    scheduled_end TIMESTAMPTZ NOT NULL,
    actual_started_at TIMESTAMPTZ NULL,
    actual_ended_at TIMESTAMPTZ NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
    session_token VARCHAR(64) NULL,
    checkin_pin VARCHAR(6) NULL,
    qr_payload TEXT NULL,
    virtual_meeting_url VARCHAR(500) NULL,
    documentation_photo_url VARCHAR(500) NULL,
    mentor_notes TEXT NULL,
    row_status SMALLINT NOT NULL DEFAULT 1,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE INDEX IF NOT EXISTS idx_class_sessions_program_branch ON scheduled_class_sessions (program_id, branch_id, status);
CREATE INDEX IF NOT EXISTS idx_class_sessions_mentor_time ON scheduled_class_sessions (mentor_id, scheduled_start);
CREATE INDEX IF NOT EXISTS idx_class_sessions_status ON scheduled_class_sessions (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_class_sessions_creator ON scheduled_class_sessions (created_by);
CREATE INDEX IF NOT EXISTS idx_class_sessions_editor ON scheduled_class_sessions (updated_by);

CREATE TABLE IF NOT EXISTS session_attendance_records (
    id BIGSERIAL PRIMARY KEY,
    scheduled_class_session_id BIGINT NOT NULL REFERENCES scheduled_class_sessions(id) ON DELETE CASCADE,
    student_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    enrollment_id BIGINT NULL,
    attendance_status VARCHAR(30) NOT NULL DEFAULT 'absent',
    checkin_method VARCHAR(30) NULL,
    checkin_at TIMESTAMPTZ NULL,
    override_reason TEXT NULL,
    is_rescheduled BOOLEAN NOT NULL DEFAULT FALSE,
    reschedule_count INTEGER NOT NULL DEFAULT 0,
    reschedule_requested_at TIMESTAMPTZ NULL,
    reschedule_reason TEXT NULL,
    feedback_rating SMALLINT NULL,
    feedback_criteria JSON NULL,
    feedback_notes TEXT NULL,
    mentor_evaluation_notes TEXT NULL,
    row_status SMALLINT NOT NULL DEFAULT 1,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT uq_session_student_attendance UNIQUE (scheduled_class_session_id, student_id)
);

CREATE INDEX IF NOT EXISTS idx_attendance_records_student ON session_attendance_records (student_id, attendance_status);
CREATE INDEX IF NOT EXISTS idx_attendance_records_status ON session_attendance_records (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_attendance_records_creator ON session_attendance_records (created_by);
CREATE INDEX IF NOT EXISTS idx_attendance_records_editor ON session_attendance_records (updated_by);

-- ------------------------------------------------------------------------------
-- 3. 2026_12_07_000003_create_program_external_links_table
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS program_external_links (
    id BIGSERIAL PRIMARY KEY,
    program_id BIGINT NULL REFERENCES programs(id) ON DELETE CASCADE,
    program_section_id BIGINT NULL,
    title VARCHAR(255) NOT NULL,
    target_url TEXT NOT NULL,
    description TEXT NULL,
    is_open_new_tab BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_locked_by_installment BOOLEAN NOT NULL DEFAULT FALSE,
    row_status SMALLINT NOT NULL DEFAULT 1,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE INDEX IF NOT EXISTS idx_external_links_program ON program_external_links (program_id, program_section_id, row_status);
CREATE INDEX IF NOT EXISTS idx_external_links_status ON program_external_links (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_external_links_creator ON program_external_links (created_by);
CREATE INDEX IF NOT EXISTS idx_external_links_editor ON program_external_links (updated_by);

-- ------------------------------------------------------------------------------
-- 4. 2026_12_07_000004_create_certificate_templates_and_upgrade_certificates
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS certificate_templates (
    id BIGSERIAL PRIMARY KEY,
    program_id BIGINT NULL REFERENCES programs(id) ON DELETE SET NULL,
    name VARCHAR(255) NOT NULL,
    serial_prefix VARCHAR(40) NOT NULL DEFAULT 'ARK/PRG',
    signer_name VARCHAR(255) NOT NULL,
    signer_title VARCHAR(255) NOT NULL DEFAULT 'Direktur Akademik',
    background_image_url VARCHAR(500) NULL,
    layout_config JSON NULL,
    min_cbt_score NUMERIC(5,2) NOT NULL DEFAULT 60.00,
    min_attendance_percentage NUMERIC(5,2) NOT NULL DEFAULT 80.00,
    requires_manual_approval BOOLEAN NOT NULL DEFAULT TRUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    row_status SMALLINT NOT NULL DEFAULT 1,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE INDEX IF NOT EXISTS idx_cert_templates_program_active ON certificate_templates (program_id, is_active, row_status);
CREATE INDEX IF NOT EXISTS idx_cert_templates_status_created ON certificate_templates (row_status, created_at);
CREATE INDEX IF NOT EXISTS idx_cert_templates_creator ON certificate_templates (created_by);
CREATE INDEX IF NOT EXISTS idx_cert_templates_editor ON certificate_templates (updated_by);

ALTER TABLE program_certificates
    ADD COLUMN IF NOT EXISTS certificate_template_id BIGINT NULL REFERENCES certificate_templates(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
    ADD COLUMN IF NOT EXISTS approved_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS approved_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS revoked_reason VARCHAR(500) NULL,
    ADD COLUMN IF NOT EXISTS created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS updated_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL;

CREATE INDEX IF NOT EXISTS idx_program_certs_approval_status ON program_certificates (approval_status, issued_at);
CREATE INDEX IF NOT EXISTS idx_program_certs_creator ON program_certificates (created_by);
CREATE INDEX IF NOT EXISTS idx_program_certs_editor ON program_certificates (updated_by);

-- ------------------------------------------------------------------------------
-- 5. 2026_12_07_000005_align_warm_monochrome_default_palette
-- ------------------------------------------------------------------------------
UPDATE color_palettes SET is_default = FALSE;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM color_palettes WHERE name = 'Warm Monochrome Minimalist') THEN
        UPDATE color_palettes
        SET
            is_default = TRUE,
            "primary" = '#111111',
            secondary = '#F4F3F0',
            destructive = '#9F2F2D',
            muted = '#F7F6F3',
            accent = '#EAEAEA',
            foreground = '#111111',
            background = '#FBFBFA',
            card = '#FFFFFF',
            card_foreground = '#111111',
            popover = '#FFFFFF',
            popover_foreground = '#111111',
            border = '#EAEAEA',
            input = '#E5E5E3',
            ring = '#111111',
            chart_one = '#111111',
            chart_two = '#1F6C9F',
            chart_three = '#346538',
            chart_four = '#956400',
            chart_five = '#9F2F2D',
            dark_colors = '{"primary":"#525252","secondary":"#27272A","destructive":"#E04F44","muted":"#27272A","accent":"#27272A","foreground":"#F4F4F2","background":"#111113","card":"#18181B","cardForeground":"#F4F4F2","popover":"#18181B","popoverForeground":"#F4F4F2","border":"#27272A","input":"#27272A","ring":"#525252"}'::json,
            updated_at = NOW()
        WHERE name = 'Warm Monochrome Minimalist';
    ELSE
        INSERT INTO color_palettes (
            name, "primary", secondary, destructive, muted, accent,
            foreground, background, card, card_foreground, popover, popover_foreground,
            border, input, ring, chart_one, chart_two, chart_three, chart_four, chart_five,
            dark_colors, is_default, created_at, updated_at
        ) VALUES (
            'Warm Monochrome Minimalist', '#111111', '#F4F3F0', '#9F2F2D', '#F7F6F3', '#EAEAEA',
            '#111111', '#FBFBFA', '#FFFFFF', '#111111', '#FFFFFF', '#111111',
            '#EAEAEA', '#E5E5E3', '#111111', '#111111', '#1F6C9F', '#346538', '#956400', '#9F2F2D',
            '{"primary":"#525252","secondary":"#27272A","destructive":"#E04F44","muted":"#27272A","accent":"#27272A","foreground":"#F4F4F2","background":"#111113","card":"#18181B","cardForeground":"#F4F4F2","popover":"#18181B","popoverForeground":"#F4F4F2","border":"#27272A","input":"#27272A","ring":"#525252"}'::json,
            TRUE, NOW(), NOW()
        );
    END IF;
END $$;

-- Clear database cache entry for active theme if using database cache driver
DELETE FROM cache WHERE key LIKE '%theme:active_palette%';

-- ------------------------------------------------------------------------------
-- 6. Register migrations in Laravel's migrations table
-- ------------------------------------------------------------------------------
DO $$
DECLARE
    next_batch INTEGER;
BEGIN
    SELECT COALESCE(MAX(batch), 0) + 1 INTO next_batch FROM migrations;

    INSERT INTO migrations (migration, batch)
    SELECT m, next_batch
    FROM UNNEST(ARRAY[
        '2026_12_07_000001_upgrade_mentor_schedules_for_available_time',
        '2026_12_07_000002_create_schedule_components_and_evaluations_tables',
        '2026_12_07_000003_create_program_external_links_table',
        '2026_12_07_000004_create_certificate_templates_and_upgrade_certificates',
        '2026_12_07_000005_align_warm_monochrome_default_palette'
    ]) AS m
    WHERE NOT EXISTS (
        SELECT 1 FROM migrations existing WHERE existing.migration = m
    );
END $$;

COMMIT;
