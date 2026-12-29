<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionsBySeedKey = [
            'admin.sidebar.personal' => 'manage_users_global|manage_roles|manage_branches|manage_mentors|manage_learning_content',
            'admin.sidebar.personal.roles' => 'manage_roles',
            'admin.sidebar.personal.branch' => 'manage_branches',
            'admin.sidebar.personal.user' => 'manage_users_global',
            'admin.sidebar.personal.mentor' => 'manage_mentors|manage_learning_content',
            'admin.sidebar.landing-page' => 'manage_cms_content|manage_landing_layout|manage_global_settings',
            'admin.sidebar.landing-page.content' => 'manage_cms_content|manage_global_settings',
            'admin.sidebar.landing-page.layout' => 'manage_landing_layout|manage_global_settings',
            'admin.sidebar.assessment' => 'assessment-context.view|assessment-question.view|manage_learning_content',
            'admin.sidebar.assessment.context' => 'assessment-context.view|manage_learning_content',
            'admin.sidebar.assessment.question' => 'assessment-question.view|manage_learning_content',
            'admin.sidebar.schedule' => 'schedule-available-time.view|schedule-physical-room.view',
            'admin.sidebar.schedule.available-time' => 'schedule-available-time.view',
            'admin.sidebar.schedule.physical-room' => 'schedule-physical-room.view|manage_branches',
            'admin.sidebar.component' => 'component-definition.view',
            'admin.sidebar.component.media-library' => 'media-asset.view|component-definition.view',
            'admin.sidebar.component.assessment' => 'assessment-blueprint.view|component-definition.view',
            'admin.sidebar.component.certificate' => 'certificate-template.view|component-definition.view',
            'admin.sidebar.component.forum' => 'component-forum.manage|component-definition.view',
            'admin.sidebar.component.participant' => 'component-participant.manage|component-definition.view',
            'admin.sidebar.component.schedule' => 'component-schedule.manage|component-definition.view',
            'admin.sidebar.component.link' => 'component-link.manage|component-definition.view',
            'admin.sidebar.workspace' => 'program.view|program-tag.manage|enrollment.view',
            'admin.sidebar.workspace.tags' => 'program-tag.manage',
            'admin.sidebar.workspace.programs' => 'program.view',
            'admin.sidebar.workspace.enrollment' => 'enrollment.view|program.view',
            'admin.sidebar.monitor' => 'monitor-proctoring.view|monitor-session.view|monitor-result.view|monitor-analysis.view|view_dashboard_learning',
            'admin.sidebar.monitor.proctoring' => 'monitor-proctoring.view|view_dashboard_learning',
            'admin.sidebar.monitor.sessions' => 'monitor-session.view|view_dashboard_learning',
            'admin.sidebar.monitor.assessment-result' => 'monitor-result.view|view_dashboard_learning',
            'admin.sidebar.monitor.analysis' => 'monitor-analysis.view|manage_learning_content',
            'admin.sidebar.monitor.certificate-validation' => 'certificate-validation.view|manage_global_settings',
            'admin.sidebar.monitor.schedule-evaluation' => 'schedule-evaluation.view|manage_learning_content',
            'admin.sidebar.materials' => 'materials-topic.view|materials-classification.manage|materials-support.manage|materials-educational.manage|manage_learning_content',
            'admin.sidebar.materials.learning-topic' => 'materials-topic.view|manage_learning_content',
            'admin.sidebar.materials.classification-support' => 'materials-classification.manage|manage_learning_content',
            'admin.sidebar.materials.topic-support' => 'materials-support.manage|manage_learning_content',
            'admin.sidebar.materials.educational' => 'materials-educational.manage|manage_learning_content',
            'admin.sidebar.finance' => 'finance-voucher.view|finance-order.view|finance-invoice.view|finance-transaction.view|finance-withdrawal.view|finance-report.view|view_finance_analytics',
            'admin.sidebar.finance.voucher' => 'finance-voucher.view|view_finance_analytics',
            'admin.sidebar.finance.order' => 'finance-order.view|view_finance_analytics',
            'admin.sidebar.finance.invoice' => 'finance-invoice.view|view_finance_analytics',
            'admin.sidebar.finance.transaction' => 'finance-transaction.view|view_finance_analytics',
            'admin.sidebar.finance.holds' => 'finance-withdrawal.view|view_finance_analytics',
            'admin.sidebar.finance.report' => 'finance-report.view|view_finance_reports',
            'admin.sidebar.store' => 'store-catalog.view|store-points.view|store-points.manage|store-shipments.view|manage_global_settings',
            'admin.sidebar.store.catalog' => 'store-catalog.view|manage_global_settings',
            'admin.sidebar.store.point' => 'store-points.view|store-points.manage|manage_global_settings',
            'admin.sidebar.store.shipment' => 'store-shipments.view|manage_global_settings',
            'admin.sidebar.system' => 'manage_menus|manage_global_settings|view_documentation',
            'admin.sidebar.system.menus' => 'manage_menus',
            'admin.sidebar.system.appearance' => 'manage_global_settings',
            'admin.sidebar.system.documentation' => 'view_documentation|manage_global_settings',
            'admin.sidebar.system.telescope' => 'manage_global_settings',
            'admin.sidebar.database' => 'database-manager.view|database-backup.view|manage_global_settings',
            'admin.sidebar.database.manager' => 'database-manager.view|manage_global_settings',
            'admin.sidebar.database.backup' => 'database-backup.view|manage_global_settings',
        ];

        foreach ($permissionsBySeedKey as $seedKey => $requiredPermission) {
            DB::table('menus')
                ->where('seed_key', $seedKey)
                ->update(['required_permission' => $requiredPermission]);
        }
    }

    public function down(): void
    {
        // Keep the canonical access rules in place; prior values differ by environment.
    }
};
