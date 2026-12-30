<?php

use App\Http\Controllers\AssetCategoriesController;
use App\Http\Controllers\AssetDocumentsController;
use App\Http\Controllers\AssetHandoversController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\HrAlertRulesController;
use App\Http\Controllers\HrDashboardController;
use App\Http\Controllers\HrHomeController;
use App\Http\Controllers\HrInboxController;
use App\Http\Controllers\HrRecurringTasksController;
use App\Http\Controllers\HrAnnouncementsController;
use App\Http\Controllers\HrContractsController;
use App\Http\Controllers\HrDocumentsController;
use App\Http\Controllers\HrDocumentMatrixController;
use App\Http\Controllers\HrDocumentTypesController;
use App\Http\Controllers\HrDocumentWaiversController;
use App\Http\Controllers\HrEmployeeFilesController;
use App\Http\Controllers\HrProfilesController;
use App\Http\Controllers\MyOnboardingController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnboardingTasksController;
use App\Http\Controllers\OnboardingTemplatesController;
use App\Http\Controllers\OnboardingTemplateTasksController;
use App\Http\Controllers\OrgChartController;
use App\Http\Controllers\StaffAccountsController;
use App\Http\Controllers\TeamApproversController;
use App\Http\Controllers\HrReceiptExportsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Các route MỞ cho mọi nhân viên đã đăng nhập (tự phục vụ / xem tài liệu được giao): vẫn có permission chi tiết,
    // controller kiểm chính chủ ở những endpoint chứa dữ liệu cá nhân (xem HrAccess::canViewEmployeeData).
    Route::get('/hr-files/{file}/download', [HrEmployeeFilesController::class, 'download'])->name('hr-files.download')->middleware('can:view-hr-profiles');
    Route::get('/hr-contracts/{contract}/download', [HrContractsController::class, 'download'])->name('hr-contracts.download')->middleware('can:view-employee-contracts');
    Route::get('/hr-contracts/{contract}/preview', [HrContractsController::class, 'preview'])->name('hr-contracts.preview')->middleware('can:view-employee-contracts');
    Route::get('/hr-contracts/{contract}/thumbnail', [HrContractsController::class, 'thumbnail'])->name('hr-contracts.thumbnail')->middleware('can:view-employee-contracts');
    Route::get('/hr-contract-files/{file}/download', [HrContractsController::class, 'downloadFile'])->name('hr-contract-files.download')->middleware('can:view-employee-contracts');
    Route::get('/hr-contract-files/{file}/preview', [HrContractsController::class, 'previewFile'])->name('hr-contract-files.preview')->middleware('can:view-employee-contracts');
    Route::get('/hr-contract-files/{file}/thumbnail', [HrContractsController::class, 'thumbnailFile'])->name('hr-contract-files.thumbnail')->middleware('can:view-employee-contracts');
    Route::get('/hr-contracts/{contract}/document', [HrContractsController::class, 'document'])->name('hr-contracts.document')->middleware('can:view-employee-contracts');
    Route::get('/hr-contracts/{contract}/document-html', [HrContractsController::class, 'documentHtml'])->name('hr-contracts.document-html')->middleware('can:view-employee-contracts');
    Route::get('/hr-documents', [HrDocumentsController::class, 'index'])->name('hr-documents.index')->middleware('can:view-documents');
    Route::get('/hr-document-versions/{version}', [HrDocumentsController::class, 'show'])->name('hr-documents.show')->middleware('can:view-documents');
    Route::get('/hr-document-versions/{version}/download', [HrDocumentsController::class, 'download'])->name('hr-documents.download')->middleware('can:view-documents');
    Route::post('/hr-document-versions/{version}/acknowledge', [HrDocumentsController::class, 'acknowledge'])->name('hr-documents.acknowledge')->middleware('can:acknowledge-documents');
    Route::get('/hr-announcements', [HrAnnouncementsController::class, 'index'])->name('hr-announcements.index')->middleware('can:view-announcements');
    Route::get('/hr-announcements/{announcement}', [HrAnnouncementsController::class, 'show'])->name('hr-announcements.show')->middleware('can:view-announcements');
    Route::get('/hr-announcements/{announcement}/image', [HrAnnouncementsController::class, 'image'])->name('hr-announcements.image')->middleware('can:view-announcements');
    Route::post('/hr-announcements/{announcement}/acknowledge', [HrAnnouncementsController::class, 'acknowledge'])->name('hr-announcements.acknowledge')->middleware('can:acknowledge-announcements');
    Route::post('/hr-announcements/{announcement}/snooze', [HrAnnouncementsController::class, 'snooze'])->name('hr-announcements.snooze')->middleware('can:acknowledge-announcements');
    Route::get('/onboarding/{onboarding}', [OnboardingController::class, 'show'])->name('onboarding.show')->middleware(\Spatie\Permission\Middleware\PermissionMiddleware::class.':view-onboarding|view-own-onboarding'); // kiểm chính chủ/phạm vi tiếp trong controller
    Route::post('/onboarding-tasks/{task}/complete', [OnboardingTasksController::class, 'complete'])->name('onboarding-tasks.complete')->middleware('can:complete-onboarding-tasks');
    Route::post('/onboarding-tasks/{task}/reopen', [OnboardingTasksController::class, 'reopen'])->name('onboarding-tasks.reopen')->middleware('can:complete-onboarding-tasks');
    Route::put('/onboarding-tasks/{task}/note', [OnboardingTasksController::class, 'note'])->name('onboarding-tasks.note')->middleware('can:complete-onboarding-tasks');
    Route::get('/my-onboarding', [MyOnboardingController::class, 'index'])->name('my-onboarding.index')->middleware('can:view-own-onboarding');

    // Khu vực Tài sản: TÁCH KHỎI Nhân sự, KHÔNG cần access-hr. Chỉ xét bộ quyền *-assets; phạm vi chi nhánh do AssetAccess quyết định.
    Route::get('/tai-san', [AssetsController::class, 'index'])->name('assets.index')->middleware('can:view-assets');
    Route::get('/tai-san/export', [AssetsController::class, 'export'])->name('assets.export')->middleware('can:export-assets');
    Route::get('/tai-san/import-template', [AssetsController::class, 'importTemplate'])->name('assets.import-template')->middleware('can:create-assets');
    Route::post('/tai-san/import', [AssetsController::class, 'import'])->name('assets.import')->middleware('can:create-assets');
    Route::post('/tai-san', [AssetsController::class, 'store'])->name('assets.store')->middleware('can:create-assets');
    Route::get('/tai-san/{asset}', [AssetsController::class, 'show'])->name('assets.show')->middleware('can:view-assets');
    Route::put('/tai-san/{asset}', [AssetsController::class, 'update'])->name('assets.update')->middleware('can:edit-assets');
    Route::post('/tai-san/{asset}/renew', [AssetsController::class, 'renew'])->name('assets.renew')->middleware('can:edit-assets');
    Route::delete('/tai-san/{asset}', [AssetsController::class, 'destroy'])->name('assets.destroy')->middleware('can:delete-assets');
    Route::post('/asset-categories', [AssetCategoriesController::class, 'store'])->name('asset-categories.store')->middleware('can:edit-assets');
    Route::put('/asset-categories/{category}', [AssetCategoriesController::class, 'update'])->name('asset-categories.update')->middleware('can:edit-assets');
    Route::delete('/asset-categories/{category}', [AssetCategoriesController::class, 'destroy'])->name('asset-categories.destroy')->middleware('can:edit-assets');
    Route::post('/asset-handovers', [AssetHandoversController::class, 'store'])->name('asset-handovers.store')->middleware('can:assign-assets');
    Route::post('/asset-returns', [AssetHandoversController::class, 'return'])->name('asset-returns.store')->middleware('can:assign-assets');
    Route::get('/asset-documents/{document}/print', [AssetDocumentsController::class, 'print'])->name('asset-documents.print')->middleware('can:view-assets');
    Route::get('/asset-documents/{document}/photos/{assignment}', [AssetDocumentsController::class, 'photo'])->name('asset-documents.photo')->middleware('can:view-assets');

    // Khu vực QUẢN TRỊ Nhân sự: chỉ role có permission `access-hr` (admin, hr, director). Chặn cả URL (403), không chỉ ẩn menu.
    Route::middleware('can:access-hr')->group(function () {
        // Lối vào khu vực Nhân sự & Lương: đã chặn bằng access-hr; controller chọn trang đầu tiên user có quyền, 403 nếu không có mục nào.
        Route::get('/hr', HrHomeController::class)->name('hr.home');
        Route::get('/hr-dashboard', [HrDashboardController::class, 'index'])->name('hr-dashboard.index')->middleware('can:view-hr-dashboard');
        Route::get('/hr-dashboard/events', [HrDashboardController::class, 'events'])->name('hr-dashboard.events')->middleware('can:view-hr-dashboard');
        Route::get('/hr-dashboard/urgent', [HrDashboardController::class, 'urgent'])->name('hr-dashboard.urgent')->middleware('can:view-hr-dashboard');
        Route::get('/hr-dashboard/metrics/{metric}', [HrDashboardController::class, 'metric'])->name('hr-dashboard.metric')->middleware('can:view-hr-dashboard');
        Route::get('/hr-inbox', [HrInboxController::class, 'index'])->name('hr-inbox.index')->middleware('can:view-hr-inbox');
        Route::get('/hr-inbox/export', [HrInboxController::class, 'export'])->name('hr-inbox.export')->middleware('can:export-hr-inbox');
        Route::post('/hr-inbox/resolutions', [HrInboxController::class, 'resolve'])->name('hr-inbox.resolve')->middleware('can:resolve-hr-inbox');
        Route::delete('/hr-inbox/resolutions/{resolution}', [HrInboxController::class, 'unresolve'])->name('hr-inbox.unresolve')->middleware('can:resolve-hr-inbox');
        Route::put('/hr-inbox/alert-rules', [HrAlertRulesController::class, 'update'])->name('hr-inbox.alert-rules')->middleware('can:manage-hr-alert-settings');
        Route::get('/hr-recurring-tasks', [HrRecurringTasksController::class, 'index'])->name('hr-recurring-tasks.index')->middleware('can:view-hr-inbox');
        Route::post('/hr-recurring-tasks', [HrRecurringTasksController::class, 'store'])->name('hr-recurring-tasks.store')->middleware('can:manage-hr-recurring-tasks');
        Route::put('/hr-recurring-tasks/{recurringTask}', [HrRecurringTasksController::class, 'update'])->name('hr-recurring-tasks.update')->middleware('can:manage-hr-recurring-tasks');
        Route::delete('/hr-recurring-tasks/{recurringTask}', [HrRecurringTasksController::class, 'destroy'])->name('hr-recurring-tasks.destroy')->middleware('can:manage-hr-recurring-tasks');
        Route::get('/org-chart', [OrgChartController::class, 'index'])->name('org-chart.index')->middleware('can:view-org-chart');
        Route::put('/org-chart/teams/{team}/headcount', [OrgChartController::class, 'updateHeadcount'])->name('org-chart.headcount')->middleware('can:edit-headcount');
        Route::get('/hr-document-matrix', [HrDocumentMatrixController::class, 'index'])->name('hr-document-matrix.index')->middleware('can:view-document-compliance');
        Route::post('/hr-document-types', [HrDocumentTypesController::class, 'store'])->name('hr-document-types.store')->middleware('can:manage-document-types');
        Route::put('/hr-document-types/{documentType}', [HrDocumentTypesController::class, 'update'])->name('hr-document-types.update')->middleware('can:manage-document-types');
        Route::delete('/hr-document-types/{documentType}', [HrDocumentTypesController::class, 'destroy'])->name('hr-document-types.destroy')->middleware('can:manage-document-types');
        Route::post('/hr-document-waivers', [HrDocumentWaiversController::class, 'store'])->name('hr-document-waivers.store')->middleware('can:edit-hr-profiles');
        Route::delete('/hr-document-waivers/{waiver}', [HrDocumentWaiversController::class, 'destroy'])->name('hr-document-waivers.destroy')->middleware('can:edit-hr-profiles');
        Route::get('/hr-profiles', [HrProfilesController::class, 'index'])->name('hr-profiles.index')->middleware('can:view-hr-profiles');
        Route::get('/hr-profiles/{employee}', [HrProfilesController::class, 'show'])->name('hr-profiles.show')->middleware('can:view-hr-profiles');
        Route::put('/hr-profiles/{employee}', [HrProfilesController::class, 'update'])->name('hr-profiles.update')->middleware('can:edit-hr-profiles');
        Route::post('/hr-profiles/{employee}/resign', [HrProfilesController::class, 'resign'])->name('hr-profiles.resign')->middleware('can:edit-hr-profiles');
        Route::post('/hr-profiles/{employee}/rehire', [HrProfilesController::class, 'rehire'])->name('hr-profiles.rehire')->middleware('can:edit-hr-profiles');
        Route::post('/hr-profiles/{employee}/files', [HrEmployeeFilesController::class, 'store'])->name('hr-files.store')->middleware('can:edit-hr-profiles');
        Route::delete('/hr-files/{file}', [HrEmployeeFilesController::class, 'destroy'])->name('hr-files.destroy')->middleware('can:edit-hr-profiles');
        Route::get('/hr-contracts', [HrContractsController::class, 'index'])->name('hr-contracts.index')->middleware('can:view-employee-contracts');
        Route::post('/hr-contracts', [HrContractsController::class, 'store'])->name('hr-contracts.store')->middleware('can:manage-employee-contracts');
        Route::put('/hr-contracts/{contract}', [HrContractsController::class, 'update'])->name('hr-contracts.update')->middleware('can:manage-employee-contracts');
        Route::delete('/hr-contracts/{contract}', [HrContractsController::class, 'destroy'])->name('hr-contracts.destroy')->middleware('can:manage-employee-contracts');
        Route::get('/hr-contracts/export', [HrContractsController::class, 'export'])->name('hr-contracts.export')->middleware('can:view-employee-contracts');
        Route::get('/hr-contracts/import-template', [HrContractsController::class, 'importTemplate'])->name('hr-contracts.import-template')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/import', [HrContractsController::class, 'import'])->name('hr-contracts.import')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/preview-draft', [HrContractsController::class, 'previewDraft'])->name('hr-contracts.preview-draft')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/{contract}/terminate', [HrContractsController::class, 'terminate'])->name('hr-contracts.terminate')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/{contract}/files', [HrContractsController::class, 'addFiles'])->name('hr-contracts.files')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/{contract}/preview-upload', [HrContractsController::class, 'previewUpload'])->name('hr-contracts.preview-upload')->middleware('can:manage-employee-contracts');
        Route::put('/hr-contracts/{contract}/document', [HrContractsController::class, 'updateDocument'])->name('hr-contracts.document.update')->middleware('can:manage-employee-contracts');
        Route::put('/hr-contracts/{contract}/document/fields', [HrContractsController::class, 'fillDocumentFields'])->name('hr-contracts.document.fields')->middleware('can:manage-employee-contracts');
        Route::post('/hr-contracts/{contract}/document/reset', [HrContractsController::class, 'resetDocument'])->name('hr-contracts.document.reset')->middleware('can:manage-employee-contracts');
        Route::middleware('can:manage-employee-contracts')->group(function () {
            Route::get('/contract-templates/samples', [\App\Http\Controllers\ContractTemplatesController::class, 'samples'])->name('contract-templates.samples')->middleware('can:manage-employee-contracts');
            Route::get('/contract-templates', [\App\Http\Controllers\ContractTemplatesController::class, 'index'])->name('contract-templates.index');
            Route::post('/contract-templates', [\App\Http\Controllers\ContractTemplatesController::class, 'store'])->name('contract-templates.store');
            Route::post('/contract-templates/restore', [\App\Http\Controllers\ContractTemplatesController::class, 'restore'])->name('contract-templates.restore');
            Route::post('/contract-templates/preview', [\App\Http\Controllers\ContractTemplatesController::class, 'renderPreview'])->name('contract-templates.render-preview')->middleware('can:manage-employee-contracts');
            Route::put('/contract-templates/{template}', [\App\Http\Controllers\ContractTemplatesController::class, 'update'])->name('contract-templates.update');
            Route::post('/contract-templates/{template}/duplicate', [\App\Http\Controllers\ContractTemplatesController::class, 'duplicate'])->name('contract-templates.duplicate');
            Route::get('/contract-templates/{template}/download', [\App\Http\Controllers\ContractTemplatesController::class, 'download'])->name('contract-templates.download');
            Route::get('/contract-templates/{template}/preview', [\App\Http\Controllers\ContractTemplatesController::class, 'preview'])->name('contract-templates.preview');
            Route::get('/contract-templates/{template}/editor', [\App\Http\Controllers\ContractTemplatesController::class, 'editor'])->name('contract-templates.editor')->middleware('can:manage-employee-contracts');
            Route::delete('/contract-templates/{template}', [\App\Http\Controllers\ContractTemplatesController::class, 'destroy'])->name('contract-templates.destroy');
            Route::put('/contract-company', [\App\Http\Controllers\ContractTemplatesController::class, 'company'])->name('contract-company.update');
        });
        Route::post('/hr-documents', [HrDocumentsController::class, 'store'])->name('hr-documents.store')->middleware('can:manage-documents');
        Route::put('/hr-documents/{document}', [HrDocumentsController::class, 'update'])->name('hr-documents.update')->middleware('can:manage-documents');
        Route::post('/hr-documents/{document}/archive', [HrDocumentsController::class, 'archive'])->name('hr-documents.archive')->middleware('can:manage-documents');
        Route::post('/hr-document-categories', [HrDocumentsController::class, 'storeCategory'])->name('hr-document-categories.store')->middleware('can:manage-documents');
        Route::put('/hr-document-categories/{category}', [HrDocumentsController::class, 'updateCategory'])->name('hr-document-categories.update')->middleware('can:manage-documents');
        Route::post('/hr-document-versions/{version}/publish', [HrDocumentsController::class, 'publish'])->name('hr-documents.publish')->middleware('can:publish-documents');
        Route::get('/hr-document-versions/{version}/receipts-export', [HrReceiptExportsController::class, 'document'])->name('hr-documents.export')->middleware('can:export-document-receipts');
        Route::post('/hr-announcements', [HrAnnouncementsController::class, 'store'])->name('hr-announcements.store')->middleware('can:manage-announcements');
        Route::post('/hr-announcements/{announcement}/duplicate', [HrAnnouncementsController::class, 'duplicate'])->name('hr-announcements.duplicate')->middleware('can:manage-announcements');
        Route::put('/hr-announcements/{announcement}', [HrAnnouncementsController::class, 'update'])->name('hr-announcements.update')->middleware('can:manage-announcements');
        Route::post('/hr-announcements/{announcement}/send', [HrAnnouncementsController::class, 'send'])->name('hr-announcements.send')->middleware('can:send-announcements');
        Route::post('/hr-announcements/{announcement}/withdraw', [HrAnnouncementsController::class, 'withdraw'])->name('hr-announcements.withdraw')->middleware('can:send-announcements');
        Route::get('/hr-announcements/{announcement}/receipts-export', [HrReceiptExportsController::class, 'announcement'])->name('hr-announcements.export')->middleware('can:export-announcement-receipts');
        Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index')->middleware('can:view-onboarding');
        Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store')->middleware('can:start-onboarding');
        Route::put('/onboarding/{onboarding}', [OnboardingController::class, 'update'])->name('onboarding.update')->middleware('can:start-onboarding');
        Route::post('/onboarding/{onboarding}/cancel', [OnboardingController::class, 'cancel'])->name('onboarding.cancel')->middleware('can:start-onboarding');
        Route::get('/onboarding/{onboarding}/print', [OnboardingController::class, 'print'])->name('onboarding.print')->middleware('can:view-onboarding');
        Route::middleware('can:manage-onboarding-templates')->group(function () {
            Route::get('/onboarding-templates', [OnboardingTemplatesController::class, 'index'])->name('onboarding-templates.index');
            Route::post('/onboarding-templates', [OnboardingTemplatesController::class, 'store'])->name('onboarding-templates.store');
            Route::put('/onboarding-templates/{template}', [OnboardingTemplatesController::class, 'update'])->name('onboarding-templates.update');
            Route::delete('/onboarding-templates/{template}', [OnboardingTemplatesController::class, 'destroy'])->name('onboarding-templates.destroy');
            Route::post('/onboarding-templates/{template}/duplicate', [OnboardingTemplatesController::class, 'duplicate'])->name('onboarding-templates.duplicate');
            Route::post('/onboarding-templates/{template}/toggle', [OnboardingTemplatesController::class, 'toggle'])->name('onboarding-templates.toggle');
            Route::post('/onboarding-templates/{template}/tasks', [OnboardingTemplateTasksController::class, 'store'])->name('onboarding-template-tasks.store');
            Route::put('/onboarding-template-tasks/{task}', [OnboardingTemplateTasksController::class, 'update'])->name('onboarding-template-tasks.update');
            Route::delete('/onboarding-template-tasks/{task}', [OnboardingTemplateTasksController::class, 'destroy'])->name('onboarding-template-tasks.destroy');
        });

        // M13 — Cấp tài khoản nhân viên + Người duyệt đơn theo đội nhóm
        Route::middleware('can:provision-staff-accounts')->group(function () {
            Route::get('/staff-accounts', [StaffAccountsController::class, 'index'])->name('staff-accounts.index');
            Route::post('/staff-accounts/provision', [StaffAccountsController::class, 'provision'])->name('staff-accounts.provision');
            Route::post('/staff-accounts/{employee}/invite', [StaffAccountsController::class, 'invite'])->name('staff-accounts.invite');
            Route::post('/staff-accounts/{employee}/lock', [StaffAccountsController::class, 'lock'])->name('staff-accounts.lock');
            Route::post('/staff-accounts/{employee}/unlock', [StaffAccountsController::class, 'unlock'])->name('staff-accounts.unlock');
        });
        Route::middleware('can:manage-team-approvers')->group(function () {
            Route::get('/team-approvers', [TeamApproversController::class, 'index'])->name('team-approvers.index');
            Route::put('/team-approvers/{team}', [TeamApproversController::class, 'update'])->name('team-approvers.update');
        });
    });
});

require __DIR__.'/payroll.php';
require __DIR__.'/insurance.php';
require __DIR__.'/recruitment.php';
require __DIR__.'/learning.php';
