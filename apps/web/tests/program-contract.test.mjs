import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const files = [
  'src/types/sales.ts',
  'src/store/useSalesStore.ts',
  'src/lib/api.ts',
  'src/components/admin/layout/AdminLayout.tsx',
  'src/components/admin/views/Programs/form.tsx',
  'src/components/admin/views/Programs/view.tsx',
];

test('full frontend reference routes and source-only admin views exist in target', async () => {
  const targetFiles = [
    'src/app/[slug]/page.tsx',
    'src/app/branch/[id]/page.tsx',
    'src/app/admin/mentors/[id]/page.tsx',
    'src/app/admin/users/[id]/page.tsx',
    'src/app/profil/[id]/statistik/page.tsx',
    'src/components/admin/views/AssessmentShared/BloggerContentEditor.tsx',
    'src/components/admin/views/Branches/view.tsx',
    'src/components/admin/views/ComponentForums/view.tsx',
    'src/components/admin/views/ComponentParticipants/view.tsx',
    'src/components/admin/views/ContentPages/view.tsx',
    'src/components/admin/views/LandingLayout/view.tsx',
    'src/components/admin/views/LearningTopics/view.tsx',
    'src/components/branch/BranchPublicPage.tsx',
    'src/components/profile/MentorWithdrawalChannelSection.tsx',
  ];

  await Promise.all(targetFiles.map((file) => assert.doesNotReject(readFile(file, 'utf8'))));
});

test('Store Points menu resolves to its existing admin view', async () => {
  const layout = await readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8');

  assert.match(layout, /const StorePointsView = lazyView\(\(\) => import\('\.\.\/views\/StorePoints\/view'\)\);/);
  assert.match(layout, /'store-points': StorePointsView,/);
});

test('checkout preserves the selected program batch through order creation', async () => {
  const [redirect, checkout] = await Promise.all([
    readFile('src/app/checkout/page.tsx', 'utf8'),
    readFile('src/components/checkout/StepCheckoutFlow.tsx', 'utf8'),
  ]);

  assert.match(redirect, /searchParams\.get\('batch_id'\)/);
  assert.match(redirect, /set\('batch_id',\s*batchId\)/);
  assert.match(checkout, /searchParams\.get\('batch_id'\)/);
  assert.match(checkout, /batch_id:\s*selectedBatchId/);
});

test('Program checkout sends the selected transfer account and follows provider redirects', async () => {
  const [checkout, orderDetail, types, api] = await Promise.all([
    readFile('src/components/checkout/StepCheckoutFlow.tsx', 'utf8'),
    readFile('src/app/orders/[id]/page.tsx', 'utf8'),
    readFile('src/types/sales.ts', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(checkout, /payment_account_id:/);
  assert.match(checkout, /program-payment-account/);
  assert.match(checkout, /window\.location\.assign\(order\.payment_url\)/);
  assert.match(orderDetail, /currentOrder\.payment_account_snapshot/);
  assert.match(orderDetail, /currentOrder\.payment_url/);
  assert.match(types, /payment_account_snapshot/);
  assert.match(api, /payment_accounts: Array/);
});

test('order filters count Program payment reversals separately for reconciliation', async () => {
  const ordersPage = await readFile('src/app/orders/page.tsx', 'utf8');
  const programCounts = ordersPage.match(/const counts: Record<ProgramStatusFilter, number> = \{([\s\S]*?)\n    \};/);

  assert.ok(programCounts, 'Program status counts should be defined');
  assert.match(programCounts[1], /payment_reversed:\s*0/);
});

test('Store checkout separates product tender from shipping payment and exposes saved instructions', async () => {
  const [checkout, orderDetail, api] = await Promise.all([
    readFile('src/components/checkout/StepCheckoutFlow.tsx', 'utf8'),
    readFile('src/app/store/orders/[id]/page.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(checkout, /payment_method:\s*usePointsForStore\s*\?\s*'points'\s*:\s*'cash'/);
  assert.match(checkout, /payment_provider:/);
  assert.match(checkout, /payment_account_id:/);
  assert.match(checkout, /shipping_method:\s*selectedShippingCode/);
  assert.match(checkout, /const shippingCost = isStoreMode \?/);
  assert.match(checkout, /method\.provider !== 'cash_at_counter'/);
  assert.match(checkout, /window\.location\.assign\(order\.payment_url\)/);
  assert.match(orderDetail, /payment_status/);
  assert.match(orderDetail, /payment_account_snapshot/);
  assert.match(orderDetail, /shipping_cost/);
  assert.match(api, /payment_provider\?:\s*'manual_transfer'\s*\|\s*'cash_at_counter'/);
});

test('checkout prices and displays the selected batch consistently', async () => {
  const checkout = await readFile('src/components/checkout/StepCheckoutFlow.tsx', 'utf8');

  assert.match(checkout, /price_override/);
  assert.match(
    checkout,
    /const subtotal = useMemo\([\s\S]*?programDueNow\(program\)/,
  );
  assert.match(checkout, /formatRupiah\(programDueNow\(currentProgram\)\)/);
  assert.match(
    checkout,
    /formatRupiah\(programDueNow\(p\)\)/,
  );
});

test('Program installment plans, Batch overrides and payment modes reach their APIs', async () => {
  const [form, programView, batches, checkout, api] = await Promise.all([
    readFile('src/components/admin/views/Programs/form.tsx', 'utf8'),
    readFile('src/components/admin/views/Programs/view.tsx', 'utf8'),
    readFile('src/components/admin/views/Programs/ProgramBatchesStep.tsx', 'utf8'),
    readFile('src/components/checkout/StepCheckoutFlow.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(form, /installments:\s*state\.installments\.map/);
  assert.match(programView, /syncInstallments/);
  assert.match(programView, /program_installment_id/);
  assert.match(batches, /installment_overrides/);
  assert.match(checkout, /payment_mode:/);
  assert.match(api, /\/admin\/programs\/\$\{id\}\/installments/);
});

test('Enrollment finance exposes audited installment due-date rescheduling', async () => {
  const [view, api] = await Promise.all([
    readFile('src/components/admin/views/Enrollments/view.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(view, /handleDueDateSubmit/);
  assert.match(view, /dueDateReason\.trim\(\)/);
  assert.match(api, /\/admin\/enrollments\/installments\/\$\{trackerId\}\/due-date/);
});

test('withdrawal channel loading reports API failures', async () => {
  const profile = await readFile(
    'src/components/profile/MentorWithdrawalChannelSection.tsx',
    'utf8',
  );

  assert.match(profile, /\.catch\(\(error\)\s*=>/);
  assert.match(profile, /Gagal memuat rekening/);
  assert.match(profile, /getErrorMessage\(error\)/);
});

test('admin withdrawal details use a finance-authorized API contract', async () => {
  const [mentorPage, api] = await Promise.all([
    readFile('src/app/admin/mentors/[id]/page.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(mentorPage, /hasPermission\('finance-withdrawal\.view'\)/);
  assert.match(mentorPage, /canViewFinance \? apiClient\.finance\.mentorWithdrawalChannels/);
  assert.match(mentorPage, /canViewFinance &&/);
  assert.match(api, /\/admin\/mentors\/\$\{mentorId\}\/withdrawal-channels/);
});

test('Store Points navigation allows roles authorized to view the policy API', async () => {
  const [layout, apiRoutes] = await Promise.all([
    readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8'),
    readFile('../api/routes/api.php', 'utf8'),
  ]);

  assert.match(
    layout,
    /'store-points': \['store-points\.view', 'store-points\.manage', 'manage_global_settings'\]/,
  );
  assert.match(
    apiRoutes,
    /Route::get\('point-policy'[\s\S]*?permission:store-points\.view\|store-points\.manage\|manage_global_settings/,
  );
});

test('database manager confirms and audits its allowlisted maintenance actions', async () => {
  const [view, controller, service, routes, api, layout] = await Promise.all([
    readFile('src/components/admin/views/DatabaseManager/view.tsx', 'utf8'),
    readFile('../api/app/Domain/System/DatabaseManagerController.php', 'utf8'),
    readFile('../api/app/Domain/System/DatabaseManagerService.php', 'utf8'),
    readFile('../api/routes/api.php', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8'),
  ]);

  assert.match(view, /window\.confirm\(actionConfirmations\[action\]\)/);
  assert.match(view, /database-manager\.execute/);
  assert.match(view, /getErrorMessage\(error/);
  assert.match(api, /DatabaseMaintenanceAction = 'clear_cache' \| 'reindex_transactions' \| 'vacuum_analyze'/);
  assert.match(layout, /'database-manager': \['database-manager\.view', 'manage_global_settings'\]/);
  assert.match(controller, /in:clear_cache,reindex_transactions,vacuum_analyze/);
  assert.match(routes, /permission:database-manager\.view\|database-manager\.execute\|manage_global_settings/);
  assert.match(service, /REINDEX TABLE CONCURRENTLY "wallet_transactions"/);
  assert.match(service, /VACUUM \(ANALYZE\) "wallet_transactions"/);
  assert.match(service, /DatabaseMaintenanceLog::create/);
  assert.doesNotMatch(service, /Cache::flush/);
  assert.match(routes, /permission:database-manager\.execute\|manage_global_settings/);
});

test('database manager reports the configured engine without claiming a fixed cloud provider', async () => {
  const [view, service] = await Promise.all([
    readFile('src/components/admin/views/DatabaseManager/view.tsx', 'utf8'),
    readFile('../api/app/Domain/System/DatabaseManagerService.php', 'utf8'),
  ]);

  assert.match(service, /getDriverName\(\)/);
  assert.match(service, /'engine' => \$engine/);
  assert.match(view, /\{metrics\?\.engine \|\| 'Database'\}/);
  assert.doesNotMatch(`${view}\n${service}`, /PostgreSQL Cloud Aiven|PostgreSQL Cloud/);
});

test('database backup view is wired to permission-protected backup and spreadsheet APIs', async () => {
  const [layout, view, api, routes, menu] = await Promise.all([
    readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8'),
    readFile('src/components/admin/views/DatabaseBackup/view.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('../api/routes/api.php', 'utf8'),
    readFile('../api/database/seeders/MenuSeeder.php', 'utf8'),
  ]);

  assert.match(layout, /const DatabaseBackupView = lazyView\(\(\) => import\('\.\.\/views\/DatabaseBackup\/view'\)\)/);
  assert.match(layout, /'database-backup': DatabaseBackupView/);
  assert.match(layout, /'database-backup': \['database-backup\.view', 'manage_global_settings'\]/);
  assert.match(view, /databaseBackup\.create/);
  assert.match(view, /databaseBackup\.restore/);
  assert.match(view, /databaseSpreadsheet\.preview/);
  assert.match(view, /databaseSpreadsheet\.apply/);
  assert.match(view, /Buat dan verifikasi backup\?/);
  assert.match(view, /RESTORE \$\{restoreBackup\.id\}/);
  assert.match(api, /databaseBackup: \{/);
  assert.match(api, /confirmation: 'CREATE BACKUP'/);
  assert.match(api, /databaseSpreadsheet: \{/);
  assert.match(routes, /permission:database-backup\.restore\|manage_global_settings/);
  assert.match(menu, /'Backup & Restore'.*admin:\/\/view\/database-backup/);
});

test('shared checkout payment accounts are permission-gated and use the admin API', async () => {
  const [layout, api, view] = await Promise.all([
    readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/components/admin/views/CheckoutPayments/view.tsx', 'utf8'),
  ]);

  assert.match(layout, /'checkout-payments': CheckoutPaymentsView/);
  assert.match(layout, /'checkout-payments': \['payment-accounts\.manage'\]/);
  assert.match(api, /\/admin\/payment-accounts/);
  assert.match(view, /apiClient\.admin\.paymentAccounts\.(list|create|update)/);
});

test('frontend uses only the modular Program contract', async () => {
  const sources = await Promise.all(files.map((file) => readFile(file, 'utf8')));
  const contract = sources.join('\n');

  assert.doesNotMatch(
    contract,
    /program[_-]?(?:level|type)|ProgramLookup|programLookups|\/admin\/master\/program-/i,
  );
  assert.match(contract, /\/admin\/programs/);
  assert.match(contract, /\/admin\/tags/);
  assert.match(contract, /component-definitions/);
  assert.match(contract, /'tags': TagsView/);
});

test('public landing shell supports reference layout without unsafe external content', async () => {
  const [page, layout, api, safeHtml, customCode] = await Promise.all([
    readFile('src/app/page.tsx', 'utf8'),
    readFile('src/components/layout/MainLayout.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/lib/safe-html.tsx', 'utf8').catch(() => ''),
    readFile('src/components/landing/CustomCodeSection.tsx', 'utf8').catch(() => ''),
  ]);

  assert.match(page, /DEFAULT_LANDING_SECTIONS/);
  assert.match(page, /SmartActionLink/);
  assert.match(layout, /AnnouncementBar/);
  assert.match(layout, /PopupOrchestrator/);
  assert.match(api, /publicLandingLayout/);
  assert.match(api, /\/public\/landing-layout/);
  assert.match(api, /landingLayout/);
  assert.match(api, /\/cms\/landing-layout/);
  assert.match(safeHtml, /sanitizeSafeUrl/);
  assert.match(safeHtml, /javascript:/i);
  assert.match(customCode, /sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"/);
  assert.doesNotMatch(customCode, /sandbox="[^"]*allow-same-origin/);
});

test('Landing Layout hydrates the direct API payload and shares homepage defaults', async () => {
  const [adminLayout, homepage, templates] = await Promise.all([
    readFile('src/components/admin/views/LandingLayout/view.tsx', 'utf8'),
    readFile('src/app/page.tsx', 'utf8'),
    readFile('src/lib/landing-layout.ts', 'utf8').catch(() => ''),
  ]);

  assert.ok(/const payload = res\?\.data;\s*applyServerLayout\(payload\);/.test(adminLayout));
  assert.ok(!/applyServerLayout\(payload\?\.layout\)/.test(adminLayout));
  assert.ok(/DEFAULT_LANDING_SECTIONS/.test(adminLayout));
  assert.ok(/DEFAULT_LANDING_SECTIONS/.test(homepage));
  assert.ok(/export const DEFAULT_LANDING_SECTIONS/.test(templates));
});

test('Landing Layout editor gate accepts its dedicated permission', async () => {
  const adminLayout = await readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8');

  assert.match(adminLayout, /'landing-layout': \[[^\]]*'manage_landing_layout'[^\]]*\]/);
});

test('Landing Layout editor and homepage support configurable hero, banner and column blocks', async () => {
  const [adminLayout, homepage, templates] = await Promise.all([
    readFile('src/components/admin/views/LandingLayout/view.tsx', 'utf8'),
    readFile('src/app/page.tsx', 'utf8'),
    readFile('src/lib/landing-layout.ts', 'utf8').catch(() => ''),
  ]);

  assert.ok(/'content_columns'/.test(templates));
  assert.ok(/'banner'/.test(templates));
  assert.ok(/Hero Template/.test(adminLayout));
  assert.ok(/Otomatis Terbaru/.test(adminLayout));
  assert.ok(/Otomatis Terfilter/.test(adminLayout));
  assert.ok(/Pilihan Manual/.test(adminLayout));
  assert.ok(/section\.type === 'banner'/.test(homepage));
  assert.ok(/section\.type === 'content_columns'/.test(homepage));
});

test('exam session uses server metadata and reference interaction shell', async () => {
  const [session, store, types, api] = await Promise.all([
    readFile('src/app/exams/session/[attemptId]/page.tsx', 'utf8'),
    readFile('src/store/useExamStore.ts', 'utf8'),
    readFile('src/types/cbt.ts', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(session, /ExamMeta/);
  assert.match(session, /submitDialogOpen/);
  assert.match(session, /breakCountdown/);
  assert.match(session, /isPausedByProctor/);
  assert.match(session, /SafeHtmlRenderer/);
  assert.match(session, /multi_tab_detected/);
  assert.match(store, /elapsedSeconds/);
  assert.match(store, /setMeta/);
  assert.match(types, /ExamMeta/);
  assert.match(api, /\& \{ meta\?: import\('\.\.\/types\/cbt'\)\.ExamMeta \}/);
});

test('exam session includes offline answer queue and service worker registration', async () => {
  const [session, layout, worker, offlineStore] = await Promise.all([
    readFile('src/app/exams/session/[attemptId]/page.tsx', 'utf8'),
    readFile('src/app/layout.tsx', 'utf8'),
    readFile('public/sw.js', 'utf8').catch(() => ''),
    readFile('src/lib/exam-offline.ts', 'utf8').catch(() => ''),
  ]);

  assert.match(session, /exam-offline|enqueueExamAnswer|flushExamAnswers/);
  assert.match(layout, /ServiceWorkerRegistrar|serviceWorker/);
  assert.match(worker, /ams-static-v1|CACHE_NAME/);
  assert.match(offlineStore, /indexedDB|openDB|idb/i);
});

test('offline resume restores a user-scoped attempt and syncs with revisions', async () => {
  const [session, offlineStore, api, worker, auth] = await Promise.all([
    readFile('src/app/exams/session/[attemptId]/page.tsx', 'utf8'),
    readFile('src/lib/exam-offline.ts', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('public/sw.js', 'utf8'),
    readFile('src/store/useAuthStore.ts', 'utf8'),
  ]);

  assert.match(offlineStore, /attemptSnapshots/);
  assert.match(offlineStore, /ownerAttempt/);
  assert.match(session, /loadExamAttemptSnapshot/);
  assert.match(session, /getPendingExamAnswerCount/);
  assert.match(api, /expected_revision/);
  assert.match(api, /idempotency_key/);
  assert.match(worker, /url\.pathname\.startsWith\('\/api\/'\)/);
  assert.match(auth, /clearUserExamData/);
  assert.match(offlineStore, /requiresReview/);
  assert.match(offlineStore, /ExamAnswersNeedReviewError/);
  assert.match(session, /resolveExamAnswerConflict/);
  assert.match(session, /Versi lokal/);
  assert.match(session, /Versi server/);
});

test('global alerts render informational feedback as a distinct state', async () => {
  const [alert, provider, store] = await Promise.all([
    readFile('src/components/ui/alert.tsx', 'utf8'),
    readFile('src/components/ui/app-alert-provider.tsx', 'utf8'),
    readFile('src/store/useAlertStore.ts', 'utf8'),
  ]);

  assert.match(alert, /info:/);
  assert.match(provider, /info: \{/);
  assert.match(provider, /ALERT_THEME\[alert\.type\]/);
  assert.match(store, /showInfo/);
});

test('admin and workspace never advertise unavailable component actions', async () => {
  const [adminStep, workspaceDetail] = await Promise.all([
    readFile('src/components/admin/views/Programs/ProgramComponentsStep.tsx', 'utf8'),
    readFile('src/app/workspace/accesses/[accessId]/page.tsx', 'utf8'),
  ]);

  assert.match(adminStep, /definition\.is_available/);
  assert.match(adminStep, /Belum tersedia/);
  assert.match(workspaceDetail, /componentRoutes/);
  assert.doesNotMatch(workspaceDetail, /`#\$\{component\.code\}`/);
});

test('student experience is driven by ProgramAccess workspace contracts', async () => {
  const [api, store, workspace, dashboard, exams] = await Promise.all([
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/store/useWorkspaceStore.ts', 'utf8'),
    readFile('src/app/workspace/page.tsx', 'utf8'),
    readFile('src/app/dashboard/page.tsx', 'utf8'),
    readFile('src/app/exams/page.tsx', 'utf8'),
  ]);

  assert.match(api, /\/workspace\/accesses\/\$\{accessId\}\/archive/);
  assert.match(api, /\/workspace\/accesses\/\$\{accessId\}\/restore/);
  assert.match(api, /\/access\/redeem-\$\{type\}/);
  assert.match(api, /program_access_id: programAccessId/);
  assert.match(store, /WorkspaceAccess/);
  assert.match(workspace, /access\.id/);
  assert.match(workspace, /access\.batch/);
  assert.match(workspace, /access\.next_session/);
  assert.doesNotMatch(dashboard, /orders|OrderItem/i);
  assert.match(dashboard, /router\.replace\('\/workspace'\)/);
  assert.match(exams, /program_access_id/);
});

test('workspace exposes authoritative progress activities and certificates', async () => {
  const [api, types, detail] = await Promise.all([
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/types/workspace.ts', 'utf8'),
    readFile('src/app/workspace/accesses/[accessId]/page.tsx', 'utf8'),
  ]);

  assert.match(api, /lessons\/\$\{lessonId\}\/complete/);
  assert.match(types, /breakdown/);
  assert.match(types, /certificate_number/);
  assert.match(detail, /componentRoutes/);
  assert.match(detail, /certificate:/);
  assert.match(detail, /Sertifikat kelulusan/);
});

test('delivery UI exposes mentor selection and acknowledged reschedule updates', async () => {
  const [api, types, detail, delivery] = await Promise.all([
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/types/workspace.ts', 'utf8'),
    readFile('src/app/workspace/accesses/[accessId]/page.tsx', 'utf8'),
    readFile('src/components/admin/views/Programs/ProgramDeliveryDialog.tsx', 'utf8'),
  ]);

  assert.match(api, /mentor-reservations/);
  assert.match(api, /session-updates\/\$\{updateId\}\/acknowledge/);
  assert.match(types, /mentor_assignment_mode/);
  assert.match(types, /SESSION_RESCHEDULED/);
  assert.match(detail, /aria-live="polite"/);
  assert.match(detail, /Pilih mentor sesi/);
  assert.match(delivery, /mentor_assignment_mode: mentorMode/);
  assert.match(api, /mentor-assignments/);
  assert.match(delivery, /ProgramMentorAssignments/);
});

test('component catalog is wired to guarded CRUD navigation', async () => {
  const [types, api, store, layout, sidebar, view, menuSeeder] = await Promise.all([
    readFile('src/types/sales.ts', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/store/useAdminStore.ts', 'utf8'),
    readFile('src/components/admin/layout/AdminLayout.tsx', 'utf8'),
    readFile('src/components/admin/layout/AdminSidebar.tsx', 'utf8'),
    readFile('src/components/admin/views/Components/view.tsx', 'utf8'),
    readFile('../api/database/seeders/MenuSeeder.php', 'utf8'),
  ]);

  assert.match(types, /ComponentHandlerTemplate/);
  assert.match(api, /component-definitions\/\$\{id\}\/restore/);
  assert.match(api, /component-definitions\/\$\{id\}\/force/);
  assert.match(store, /'components'/);
  assert.match(layout, /'components': ComponentsView/);
  assert.match(layout, /component-definition\.view/);
  assert.match(sidebar, /Blocks/);
  assert.match(view, /include_archived/);
  assert.match(view, /handler_template/);
  assert.match(menuSeeder, /admin:\/\/view\/components/);
  assert.doesNotMatch(menuSeeder, /admin:\/\/view\/curriculum-builder/);
});

test('program content management is contextual and covers every handler template', async () => {
  const [programs, contentView, genericEditor, materialEditor, contentForm, api] = await Promise.all([
    readFile('src/components/admin/views/Programs/view.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/view.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/GenericContentEditor.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/MaterialEditor.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/ContentForm.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
  ]);

  assert.match(programs, /Kelola isi/);
  assert.match(programs, /view: 'program-content'/);
  assert.match(programs, /programId: program\.id/);
  for (const handler of ['INFORMATION', 'EXTERNAL_LINK', 'FILE_DOWNLOAD', 'EMBEDDED_PAGE', 'VIDEO', 'FORM', 'IFRAME', 'NATIVE']) {
    assert.match(contentView + genericEditor + materialEditor + contentForm, new RegExp(handler));
  }
  assert.match(api, /media-assets/);
  assert.match(api, /onUploadProgress/);
  assert.match(api, /programContents/);
  assert.doesNotMatch(contentView + genericEditor + materialEditor, /object_key|content_url/);
});

test('program content authoring only exposes publish and upload controls to permitted roles', async () => {
  const [contentView, genericEditor, materialEditor, contentForm] = await Promise.all([
    readFile('src/components/admin/views/ProgramContent/view.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/GenericContentEditor.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/MaterialEditor.tsx', 'utf8'),
    readFile('src/components/admin/views/ProgramContent/ContentForm.tsx', 'utf8'),
  ]);

  assert.match(contentView, /program-content\.publish/);
  assert.match(contentView, /media-asset\.upload/);
  assert.match(genericEditor + materialEditor, /canPublish/);
  assert.match(genericEditor + materialEditor, /canUpload/);
  assert.match(contentForm, /canPublish/);
  assert.match(contentForm, /canUpload/);
  assert.match(materialEditor, /state\?\.module\?\.is_published && !canPublish/);
  assert.match(materialEditor, /state\?\.lesson\?\.is_published && !canPublish/);
});

test('workspace renders published generic and material content without exposing storage paths', async () => {
  const [detail, renderer, form, api, types, nextConfig] = await Promise.all([
    readFile('src/app/workspace/accesses/[accessId]/page.tsx', 'utf8'),
    readFile('src/components/workspace/ComponentContentRenderer.tsx', 'utf8'),
    readFile('src/components/workspace/WorkspaceForm.tsx', 'utf8'),
    readFile('src/lib/api.ts', 'utf8'),
    readFile('src/types/workspace.ts', 'utf8'),
    readFile('next.config.ts', 'utf8'),
  ]);

  for (const handler of ['INFORMATION', 'EXTERNAL_LINK', 'FILE_DOWNLOAD', 'EMBEDDED_PAGE', 'VIDEO', 'FORM', 'IFRAME', 'NATIVE']) {
    assert.match(detail + renderer + types, new RegExp(handler));
  }
  assert.match(api, /componentContents/);
  assert.match(api, /submitComponentForm/);
  assert.match(api, /responseType: 'blob'/);
  assert.match(renderer, /sandbox="allow-forms allow-popups allow-scripts"/);
  assert.match(nextConfig, /COMPONENT_IFRAME_ALLOWED_HOSTS/);
  assert.match(nextConfig, /frame-src 'self'/);
  assert.match(form, /WorkspaceFormField/);
  assert.match(detail, /content_kind/);
  assert.doesNotMatch(detail + renderer, /content_type|dangerouslySetInnerHTML|object_key/);
});
