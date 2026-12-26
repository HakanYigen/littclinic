<?php

use App\Modules\Appointments\Http\Controllers\AppointmentController;
use App\Modules\Appointments\Http\Controllers\SchedulingController;
use App\Modules\Appointments\Http\Controllers\TransportController;
use App\Modules\Attendance\Http\Controllers\AttendanceAdminController;
use App\Modules\Attendance\Http\Controllers\AttendanceSelfController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Cms\Http\Controllers\CmsPageController;
use App\Modules\Cms\Http\Controllers\CmsSiteController;
use App\Modules\Finance\Http\Controllers\CashController;
use App\Modules\Finance\Http\Controllers\CompanyController;
use App\Modules\Finance\Http\Controllers\ExpenseController;
use App\Modules\Finance\Http\Controllers\FinanceReportController;
use App\Modules\Finance\Http\Controllers\PatientInvoiceController;
use App\Modules\Finance\Http\Controllers\PatientPaymentController;
use App\Modules\Finance\Http\Controllers\SupplierController;
use App\Modules\Finance\Http\Controllers\SupplierImportController;
use App\Modules\Finance\Http\Controllers\SupplierInvoiceController;
use App\Modules\Finance\Http\Controllers\SupplierPaymentController;
use App\Modules\Laboratory\Http\Controllers\LaboratoryOrderController;
use App\Modules\Laboratory\Http\Controllers\LaboratoryTestController;
use App\Modules\Laboratory\Http\Controllers\SpecimenController;
use App\Modules\Laboratory\Http\Controllers\SpecimenTypeController;
use App\Modules\Laboratory\Http\Controllers\TestCategoryController;
use App\Modules\Laboratory\Http\Controllers\TestPanelController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Notifications\Http\Controllers\ReminderController;
use App\Modules\Patients\Http\Controllers\PatientAddressController;
use App\Modules\Patients\Http\Controllers\PatientConsentController;
use App\Modules\Patients\Http\Controllers\PatientContactController;
use App\Modules\Patients\Http\Controllers\PatientController;
use App\Modules\Patients\Http\Controllers\PatientDocumentController;
use App\Modules\Patients\Http\Controllers\PatientImportController;
use App\Modules\Patients\Http\Controllers\PatientNoteController;
use App\Modules\Patients\Http\Controllers\PatientTagController;
use App\Modules\Printing\Http\Controllers\PrinterAgentController;
use App\Modules\Printing\Http\Controllers\PrinterDeviceController;
use App\Modules\Printing\Http\Controllers\PrintJobController;
use App\Modules\Reports\Http\Controllers\DashboardController;
use App\Modules\Reports\Http\Controllers\SalaryController;
use App\Modules\Reports\Http\Controllers\StaffReportController;
use App\Modules\Services\Http\Controllers\ServiceCategoryController;
use App\Modules\Services\Http\Controllers\ServiceController;
use App\Modules\System\Http\Controllers\SystemController;
use App\Modules\Users\Http\Controllers\EmployeeController;
use App\Modules\Users\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| LittClinic API — /api/v1
|--------------------------------------------------------------------------
| Kimlik doğrulama: Sanctum (Bearer token). Yetki kontrolleri iki katmanlı:
| permission middleware (katalog işlemleri) + Policy (hasta kaynak işlemleri).
| NOT: `api/v1` prefix'i bootstrap/app.php'de (apiPrefix) tanımlıdır.
*/

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Panel/giriş ekranı marka bilgisi (herkese açık; yalnızca logo ve işletme adı).
Route::get('/site/branding', [CmsSiteController::class, 'branding'])->middleware('throttle:api');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::post('/auth/mfa/setup', [AuthController::class, 'mfaSetup']);
    Route::post('/auth/mfa/confirm', [AuthController::class, 'mfaConfirm']);
    Route::post('/auth/mfa/disable', [AuthController::class, 'mfaDisable']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view');
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->middleware('permission:users.deactivate');
    Route::get('/user-roles', [UserController::class, 'roles'])->middleware('permission:users.roles.manage');
    Route::patch('/users/{user}/roles', [UserController::class, 'updateRoles'])->middleware('permission:users.roles.manage');
    Route::patch('/users/{user}/employee', [UserController::class, 'updateEmployee'])->middleware('permission:users.update');

    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::post('/employees', [EmployeeController::class, 'store']);
    Route::patch('/employees/{employee}', [EmployeeController::class, 'update']);

    /*
    |---------------------------------------------------------------
    | Hastalar (Policy: patients.*)
    |---------------------------------------------------------------
    */
    Route::get('/patients', [PatientController::class, 'index']);
    Route::get('/patients/service-groups', [PatientController::class, 'serviceGroups']);
    Route::post('/patients', [PatientController::class, 'store']);
    Route::post('/imports/patients', [PatientImportController::class, 'store'])->middleware('permission:patients.create');
    Route::get('/patients/{patient}', [PatientController::class, 'show']);
    Route::patch('/patients/{patient}', [PatientController::class, 'update']);
    Route::post('/patients/{patient}/archive', [PatientController::class, 'archive']);
    Route::patch('/patients/{patient}/restriction', [PatientController::class, 'updateRestriction']);
    Route::delete('/patients/{patient}', [PatientController::class, 'destroy']);
    Route::get('/patients/{patient}/timeline', [PatientController::class, 'timeline']);
    Route::get('/patients/{patient}/communication-history', [PatientController::class, 'communicationHistory']);

    Route::scopeBindings()->group(function () {
        Route::get('/patients/{patient}/contacts', [PatientContactController::class, 'index']);
        Route::post('/patients/{patient}/contacts', [PatientContactController::class, 'store']);
        Route::patch('/patients/{patient}/contacts/{contact}', [PatientContactController::class, 'update']);
        Route::post('/patients/{patient}/contacts/{contact}/make-primary', [PatientContactController::class, 'makePrimary']);
        Route::post('/patients/{patient}/contacts/{contact}/deactivate', [PatientContactController::class, 'deactivate']);

        Route::get('/patients/{patient}/addresses', [PatientAddressController::class, 'index']);
        Route::post('/patients/{patient}/addresses', [PatientAddressController::class, 'store']);
        Route::patch('/patients/{patient}/addresses/{address}', [PatientAddressController::class, 'update']);

        Route::get('/patients/{patient}/notes', [PatientNoteController::class, 'index']);
        Route::post('/patients/{patient}/notes', [PatientNoteController::class, 'store']);

        Route::get('/patients/{patient}/documents', [PatientDocumentController::class, 'index']);
        Route::post('/patients/{patient}/documents', [PatientDocumentController::class, 'store']);
        Route::get('/patients/{patient}/documents/{document}/download', [PatientDocumentController::class, 'download']);

        Route::get('/patients/{patient}/consents', [PatientConsentController::class, 'index']);
        Route::post('/patients/{patient}/consents', [PatientConsentController::class, 'store']);

        Route::post('/patients/{patient}/tags', [PatientTagController::class, 'attach']);
        Route::delete('/patients/{patient}/tags/{tag}', [PatientTagController::class, 'detach']);
    });

    Route::get('/patient-tags', [PatientTagController::class, 'index']);
    Route::post('/patient-tags', [PatientTagController::class, 'store']);

    /*
    |---------------------------------------------------------------
    | Hizmet kataloğu (permission: services.*)
    |---------------------------------------------------------------
    */
    Route::get('/services', [ServiceController::class, 'index'])->middleware('permission:services.view');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->middleware('permission:services.view');
    Route::post('/services', [ServiceController::class, 'store'])->middleware('permission:services.manage');
    Route::patch('/services/{service}', [ServiceController::class, 'update'])->middleware('permission:services.manage');
    Route::post('/services/{service}/prices', [ServiceController::class, 'storePrice'])->middleware('permission:services.manage');

    Route::get('/service-categories', [ServiceCategoryController::class, 'index'])->middleware('permission:services.view');
    Route::post('/service-categories', [ServiceCategoryController::class, 'store'])->middleware('permission:services.manage');
    Route::patch('/service-categories/{category}', [ServiceCategoryController::class, 'update'])->middleware('permission:services.manage');

    /*
    |---------------------------------------------------------------
    | Laboratuvar kataloğu (permission: services.lab.manage)
    |---------------------------------------------------------------
    */
    Route::get('/laboratory/tests', [LaboratoryTestController::class, 'index'])->middleware('permission:services.view');
    Route::get('/laboratory/tests/{test}', [LaboratoryTestController::class, 'show'])->middleware('permission:services.view');
    Route::post('/laboratory/tests', [LaboratoryTestController::class, 'store'])->middleware('permission:services.lab.manage');
    Route::patch('/laboratory/tests/{test}', [LaboratoryTestController::class, 'update'])->middleware('permission:services.lab.manage');
    Route::post('/laboratory/tests/{test}/approve', [LaboratoryTestController::class, 'approve'])->middleware('permission:services.lab.manage');

    Route::get('/laboratory/test-categories', [TestCategoryController::class, 'index'])->middleware('permission:services.view');
    Route::post('/laboratory/test-categories', [TestCategoryController::class, 'store'])->middleware('permission:services.lab.manage');
    Route::patch('/laboratory/test-categories/{category}', [TestCategoryController::class, 'update'])->middleware('permission:services.lab.manage');

    Route::get('/laboratory/test-panels', [TestPanelController::class, 'index'])->middleware('permission:services.view');
    Route::post('/laboratory/test-panels', [TestPanelController::class, 'store'])->middleware('permission:services.lab.manage');
    Route::patch('/laboratory/test-panels/{panel}', [TestPanelController::class, 'update'])->middleware('permission:services.lab.manage');
    Route::post('/laboratory/test-panels/{panel}/approve', [TestPanelController::class, 'approve'])->middleware('permission:services.lab.manage');

    Route::get('/laboratory/specimen-types', [SpecimenTypeController::class, 'index'])->middleware('permission:services.view');
    Route::post('/laboratory/specimen-types', [SpecimenTypeController::class, 'store'])->middleware('permission:services.lab.manage');
    Route::patch('/laboratory/specimen-types/{type}', [SpecimenTypeController::class, 'update'])->middleware('permission:services.lab.manage');

    /*
    |---------------------------------------------------------------
    | Laboratuvar talepleri, numune ve barkod (Faz 4)
    |---------------------------------------------------------------
    */
    Route::get('/laboratory/orders', [LaboratoryOrderController::class, 'index'])->middleware('permission:lab_orders.view');
    Route::post('/laboratory/orders', [LaboratoryOrderController::class, 'store'])->middleware('permission:lab_orders.create');
    Route::get('/laboratory/orders/{order}', [LaboratoryOrderController::class, 'show'])->middleware('permission:lab_orders.view');
    Route::post('/laboratory/orders/{order}/cancel', [LaboratoryOrderController::class, 'cancel'])->middleware('permission:lab_orders.manage');
    Route::get('/laboratory/orders/{order}/specimen-suggestion', [SpecimenController::class, 'suggestion'])->middleware('permission:lab_orders.view');
    // Numune oluşturma: mükerrer istek aynı kaydı döndürür (Idempotency-Key)
    Route::post('/laboratory/orders/{order}/specimens', [SpecimenController::class, 'storeForOrder'])
        ->middleware(['permission:specimens.collect', 'idempotent']);

    Route::get('/specimens', [SpecimenController::class, 'index'])->middleware('permission:lab_orders.view');
    Route::get('/specimens/{specimen}', [SpecimenController::class, 'show'])->middleware('permission:lab_orders.view');
    Route::post('/specimens/{specimen}/collect', [SpecimenController::class, 'collect'])->middleware('permission:specimens.collect');
    Route::post('/specimens/{specimen}/handover', [SpecimenController::class, 'handover'])->middleware('permission:specimens.status.manage');
    Route::post('/specimens/{specimen}/reprint', [SpecimenController::class, 'reprint'])->middleware('permission:specimens.reprint');
    Route::post('/specimens/{specimen}/print', [SpecimenController::class, 'print'])->middleware('permission:specimens.print');
    Route::post('/specimens/{specimen}/cancel', [SpecimenController::class, 'cancel'])->middleware('permission:specimens.status.manage');

    /*
    |---------------------------------------------------------------
    | Baskı: yazıcı cihazları ve kuyruk (Faz 5)
    |---------------------------------------------------------------
    */
    Route::get('/printer-devices', [PrinterDeviceController::class, 'index'])->middleware('permission:printing.jobs.view');
    Route::post('/printer-devices', [PrinterDeviceController::class, 'store'])->middleware('permission:printing.devices.manage');
    Route::patch('/printer-devices/{device}', [PrinterDeviceController::class, 'update'])->middleware('permission:printing.devices.manage');
    Route::post('/printer-devices/{device}/test-print', [PrinterDeviceController::class, 'testPrint'])->middleware('permission:printing.devices.manage');
    Route::get('/print-jobs', [PrintJobController::class, 'index'])->middleware('permission:printing.jobs.view');

    /*
    |---------------------------------------------------------------
    | Randevu ve takvim (permission/gate: appointments.*)
    |---------------------------------------------------------------
    */
    Route::get('/appointments', [AppointmentController::class, 'index']);
    Route::post('/appointments', [AppointmentController::class, 'store']);
    Route::post('/appointments/bulk', [AppointmentController::class, 'bulkStore']);
    Route::post('/appointments/availability', [AppointmentController::class, 'availability']);
    Route::get('/appointments/{appointment}', [AppointmentController::class, 'show']);
    Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update']);
    Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
    Route::delete('/appointments/{appointment}', [AppointmentController::class, 'destroy']);
    Route::post('/appointments/{appointment}/reactivate', [AppointmentController::class, 'reactivate']);
    Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm']);
    Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete']);
    Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow']);

    /*
    |---------------------------------------------------------------
    | Ulaşım: sürücü/araç/görevler (permission: transport.*)
    |---------------------------------------------------------------
    */
    Route::get('/drivers', [TransportController::class, 'drivers']);
    Route::post('/drivers', [TransportController::class, 'storeDriver']);
    Route::patch('/drivers/{driver}', [TransportController::class, 'updateDriver']);
    Route::get('/vehicles', [TransportController::class, 'vehicles']);
    Route::post('/vehicles', [TransportController::class, 'storeVehicle']);
    Route::patch('/vehicles/{vehicle}', [TransportController::class, 'updateVehicle']);
    Route::get('/transport/assignments', [TransportController::class, 'assignments']);
    Route::post('/appointments/{appointment}/transport', [TransportController::class, 'plan']);
    Route::post('/transport/assignments/{assignment}/complete', [TransportController::class, 'complete']);
    Route::post('/transport/assignments/{assignment}/cancel', [TransportController::class, 'cancel']);

    /*
    |---------------------------------------------------------------
    | Çizelgeleme: çakışmalar ve ayarlar
    |---------------------------------------------------------------
    */
    Route::get('/scheduling/conflicts', [SchedulingController::class, 'conflicts']);
    Route::patch('/scheduling/conflicts/{conflict}/resolve', [SchedulingController::class, 'resolveConflict']);
    Route::get('/scheduling/settings', [SchedulingController::class, 'settings']);
    Route::patch('/scheduling/settings', [SchedulingController::class, 'updateSettings']);

    /*
    |---------------------------------------------------------------
    | Puantaj (Faz 7)
    |---------------------------------------------------------------
    */
    // Personel kendi giriş/çıkışını yapar (sunucu zaman damgası)
    Route::get('/attendance/me', [AttendanceSelfController::class, 'me'])->middleware('permission:attendance.self.clock');
    Route::post('/attendance/clock-in', [AttendanceSelfController::class, 'clockIn'])->middleware('permission:attendance.self.clock');
    Route::post('/attendance/clock-out', [AttendanceSelfController::class, 'clockOut'])->middleware('permission:attendance.self.clock');

    // Yönetici: kayıtlar, düzeltme talepleri/onay, vardiya, izin
    Route::get('/attendance', [AttendanceAdminController::class, 'index'])->middleware('permission:attendance.manage');
    Route::post('/attendance/{attendance}/corrections', [AttendanceAdminController::class, 'requestCorrection'])->middleware('permission:attendance.manage');
    Route::get('/attendance/corrections', [AttendanceAdminController::class, 'corrections'])->middleware('permission:attendance.manage');
    Route::post('/attendance/corrections/{correction}/decide', [AttendanceAdminController::class, 'decideCorrection'])->middleware('permission:attendance.manage');
    Route::get('/attendance/shifts', [AttendanceAdminController::class, 'shifts'])->middleware('permission:attendance.manage');
    Route::post('/attendance/shifts', [AttendanceAdminController::class, 'storeShift'])->middleware('permission:attendance.manage');
    Route::get('/attendance/leaves', [AttendanceAdminController::class, 'leaves'])->middleware('permission:attendance.manage');
    Route::post('/attendance/leaves', [AttendanceAdminController::class, 'storeLeave'])->middleware('permission:attendance.manage');
    Route::post('/attendance/leaves/{leave}/decide', [AttendanceAdminController::class, 'decideLeave'])->middleware('permission:attendance.manage');

    // Raporlar (Excel/CSV dışa aktarım yetki kontrollü)
    Route::get('/attendance/report', [AttendanceAdminController::class, 'report'])->middleware('permission:attendance.reports.view');
    Route::get('/attendance/report/export', [AttendanceAdminController::class, 'export'])->middleware('permission:attendance.reports.view');

    /*
    |---------------------------------------------------------------
    | Finans ve Kasa (Faz 6)
    |---------------------------------------------------------------
    */
    Route::get('/payment-methods', [CashController::class, 'paymentMethods']);
    Route::get('/expense-categories', [CashController::class, 'expenseCategories']);
    Route::post('/expense-categories', [CashController::class, 'storeExpenseCategory']);

    Route::get('/companies', [CompanyController::class, 'index']);
    Route::post('/companies', [CompanyController::class, 'store']);
    Route::patch('/companies/{company}', [CompanyController::class, 'update']);

    // Hasta borç hesabı: fatura + parçalı tahsilat
    Route::get('/patient-invoices/invoiced', [PatientInvoiceController::class, 'invoiced']);
    Route::get('/patients/{patient}/invoices', [PatientInvoiceController::class, 'index']);
    Route::post('/patients/{patient}/invoices', [PatientInvoiceController::class, 'store']);
    Route::post('/patients/{patient}/payments', [PatientPaymentController::class, 'store'])->middleware('idempotent');
    Route::post('/patient-payments/{payment}/cancel', [PatientPaymentController::class, 'cancel']);

    // Tedarikçi ve giderler
    Route::get('/suppliers', [SupplierController::class, 'index']);
    Route::post('/suppliers', [SupplierController::class, 'store']);
    Route::post('/imports/suppliers', [SupplierImportController::class, 'store'])->middleware('permission:finance.suppliers.manage');
    Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update']);

    Route::get('/supplier-invoices', [SupplierInvoiceController::class, 'index']);
    Route::post('/supplier-invoices', [SupplierInvoiceController::class, 'store']);
    Route::get('/supplier-invoices/{invoice}', [SupplierInvoiceController::class, 'show']);
    Route::post('/supplier-invoices/{invoice}/cancel', [SupplierInvoiceController::class, 'cancel']);
    Route::post('/supplier-payments', [SupplierPaymentController::class, 'store']);
    Route::post('/supplier-payments/{payment}/cancel', [SupplierPaymentController::class, 'cancel']);

    // Kasa > Yeni Gider (şirket bazlı alanlarla; idempotent)
    Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('idempotent');

    // Kasa hareketleri, özet, kapanış, düzeltme, transfer
    Route::post('/cash/entries', [CashController::class, 'storeEntry'])->middleware('idempotent');
    Route::get('/cash/transactions', [CashController::class, 'transactions']);
    Route::get('/cash/overview', [CashController::class, 'overview']);
    Route::get('/cash/summary', [CashController::class, 'summary']);
    Route::get('/cash/closings', [CashController::class, 'closings']);
    Route::get('/cash/closings/{closing}', [CashController::class, 'showClosing']);
    Route::post('/cash/closings', [CashController::class, 'close']);
    Route::post('/cash/closings/{closing}/approve', [CashController::class, 'approve']);
    Route::post('/cash/closings/{closing}/corrections', [CashController::class, 'correction']);
    Route::post('/cash/transfers', [CashController::class, 'transfer']);

    // Şirket bazlı gider raporları
    Route::get('/finance/reports/company-expenses', [FinanceReportController::class, 'companyExpenses']);

    /*
    |---------------------------------------------------------------
    | Bildirimler (Faz 8): geçmiş, şablonlar, bağlantı durumu, test
    |---------------------------------------------------------------
    */
    Route::get('/notifications/logs', [NotificationController::class, 'logs'])->middleware('permission:notifications.logs.view');
    Route::get('/notifications/templates', [NotificationController::class, 'templates'])->middleware('permission:notifications.logs.view');
    Route::patch('/notifications/templates/{template}', [NotificationController::class, 'updateTemplate'])->middleware('permission:notifications.templates.manage');
    Route::get('/notifications/status', [NotificationController::class, 'status'])->middleware('permission:notifications.logs.view');
    Route::post('/notifications/test', [NotificationController::class, 'testSend'])->middleware('permission:notifications.templates.manage');

    // Kişiye özel panel içi hatırlatıcılar (her authenticated kullanıcı)
    Route::get('/reminders', [ReminderController::class, 'index']);
    Route::post('/reminders', [ReminderController::class, 'store']);
    Route::post('/reminders/{reminder}/dismiss', [ReminderController::class, 'dismiss']);
    Route::delete('/reminders/{reminder}', [ReminderController::class, 'destroy']);

    /*
    |---------------------------------------------------------------
    | Dashboard, personel raporları ve sistem (Faz 10)
    |---------------------------------------------------------------
    */
    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/reports/staff', [StaffReportController::class, 'index'])->middleware('permission:reports.staff.view');
    Route::get('/reports/salaries', [SalaryController::class, 'index']);
    Route::get('/reports/staff/{employee}', [StaffReportController::class, 'show'])->middleware('permission:reports.staff.view');
    Route::get('/reports/staff/{employee}/history', [StaffReportController::class, 'history'])->middleware('permission:reports.staff.view');
    Route::get('/reports/staff/{employee}/daily/{date}', [StaffReportController::class, 'daily'])->middleware('permission:reports.staff.view');
    Route::get('/reports/staff/{employee}/export', [StaffReportController::class, 'export'])->middleware('permission:reports.staff.export');
    Route::patch('/reports/staff/{employee}/profile', [StaffReportController::class, 'updateProfile'])->middleware('permission:users.update');
    Route::delete('/reports/staff/{employee}', [StaffReportController::class, 'destroy'])->middleware('permission:users.update');
    Route::post('/reports/staff/{employee}/photo', [StaffReportController::class, 'uploadPhoto'])->middleware('permission:users.update');

    Route::get('/system/queue-status', [SystemController::class, 'queueStatus'])->middleware('permission:settings.manage');

    /*
    |---------------------------------------------------------------
    | CMS (Faz 9): sayfalar, menü, medya, bloklar, ayarlar, yönlendirme
    |---------------------------------------------------------------
    */
    Route::get('/cms/pages', [CmsPageController::class, 'index'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/pages', [CmsPageController::class, 'store'])->middleware('permission:cms.pages.manage');
    Route::get('/cms/pages/{page}', [CmsPageController::class, 'show'])->middleware('permission:cms.pages.manage');
    Route::patch('/cms/pages/{page}', [CmsPageController::class, 'update'])->middleware('permission:cms.pages.manage');
    Route::delete('/cms/pages/{page}', [CmsPageController::class, 'destroy'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/pages/{page}/publish', [CmsPageController::class, 'publish'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/pages/{page}/unpublish', [CmsPageController::class, 'unpublish'])->middleware('permission:cms.pages.manage');
    Route::get('/cms/pages/{page}/revisions', [CmsPageController::class, 'revisions'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/pages/{page}/revisions/{revision}/restore', [CmsPageController::class, 'restoreRevision'])->middleware('permission:cms.pages.manage');

    Route::get('/cms/menus', [CmsSiteController::class, 'menus'])->middleware('permission:cms.menus.manage');
    Route::post('/cms/menus', [CmsSiteController::class, 'storeMenu'])->middleware('permission:cms.menus.manage');
    Route::post('/cms/menus/{menu}/items', [CmsSiteController::class, 'storeMenuItem'])->middleware('permission:cms.menus.manage');
    Route::patch('/cms/menu-items/{item}', [CmsSiteController::class, 'updateMenuItem'])->middleware('permission:cms.menus.manage');
    Route::delete('/cms/menu-items/{item}', [CmsSiteController::class, 'destroyMenuItem'])->middleware('permission:cms.menus.manage');

    Route::get('/cms/media', [CmsSiteController::class, 'media'])->middleware('permission:cms.media.manage');
    Route::post('/cms/media', [CmsSiteController::class, 'storeMedia'])->middleware('permission:cms.media.manage');
    Route::patch('/cms/media/{media}', [CmsSiteController::class, 'updateMedia'])->middleware('permission:cms.media.manage');
    Route::delete('/cms/media/{media}', [CmsSiteController::class, 'destroyMedia'])->middleware('permission:cms.media.manage');

    Route::get('/cms/blocks/{type}', [CmsSiteController::class, 'blocks'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/blocks/{type}', [CmsSiteController::class, 'storeBlock'])->middleware('permission:cms.pages.manage');
    Route::patch('/cms/blocks/{type}/{id}', [CmsSiteController::class, 'updateBlock'])->middleware('permission:cms.pages.manage');
    Route::delete('/cms/blocks/{type}/{id}', [CmsSiteController::class, 'destroyBlock'])->middleware('permission:cms.pages.manage');

    Route::get('/cms/settings', [CmsSiteController::class, 'settings'])->middleware('permission:settings.manage');
    Route::patch('/cms/settings', [CmsSiteController::class, 'updateSettings'])->middleware('permission:settings.manage');

    Route::get('/cms/redirects', [CmsSiteController::class, 'redirects'])->middleware('permission:cms.pages.manage');
    Route::post('/cms/redirects', [CmsSiteController::class, 'storeRedirect'])->middleware('permission:cms.pages.manage');
    Route::patch('/cms/redirects/{redirect}', [CmsSiteController::class, 'updateRedirect'])->middleware('permission:cms.pages.manage');
    Route::delete('/cms/redirects/{redirect}', [CmsSiteController::class, 'destroyRedirect'])->middleware('permission:cms.pages.manage');

    Route::get('/cms/contact-messages', [CmsSiteController::class, 'contactMessages'])->middleware('permission:cms.pages.manage');
    Route::patch('/cms/contact-messages/{message}', [CmsSiteController::class, 'updateContactMessage'])->middleware('permission:cms.pages.manage');
});

/*
|-----------------------------------------------------------------------
| Printer Agent API (cihaz token'ı; kullanıcı oturumu yok)
|-----------------------------------------------------------------------
*/
Route::prefix('printer/agent')->middleware('printer.agent')->group(function () {
    Route::post('/heartbeat', [PrinterAgentController::class, 'heartbeat']);
    Route::post('/claim', [PrinterAgentController::class, 'claim']);
    Route::post('/jobs/{job}/ack', [PrinterAgentController::class, 'ack']);
});
