<?php

/**
 * Yetki kataloğu — `permissions` tablosunun tek kaynağı.
 * İsimlendirme: {modül}.{kaynak}.{eylem}. Hem backend (gate/middleware)
 * hem frontend (menü görünürlüğü) bu kataloğu kullanır.
 * NOT: Menüyü gizlemek güvenlik değildir; her endpoint backend'de kontrol edilir.
 */
return [

    'catalog' => [

        'users' => [
            'users.view' => 'Kullanıcıları listeleme/görüntüleme',
            'users.create' => 'Kullanıcı oluşturma',
            'users.update' => 'Kullanıcı düzenleme',
            'users.deactivate' => 'Kullanıcı pasife alma',
            'users.roles.manage' => 'Rol atama/çıkarma',
        ],

        'patients' => [
            'patients.view' => 'Hasta listeleme/görüntüleme',
            'patients.create' => 'Hasta oluşturma',
            'patients.update' => 'Hasta düzenleme',
            'patients.archive' => 'Hasta arşivleme',
            'patients.delete' => 'Hastayı kalıcı olarak silme',
            'patients.contacts.manage' => 'İletişim kişileri yönetimi',
            'patients.notes.manage' => 'Hasta notları yönetimi (hassas)',
            'patients.documents.manage' => 'Hasta belgeleri yönetimi',
            'patients.finance.view' => 'Hasta finans verisini görme',
        ],

        'appointments' => [
            'appointments.view' => 'Randevuları listeleme/görüntüleme',
            'appointments.create' => 'Randevu oluşturma',
            'appointments.update' => 'Randevu düzenleme',
            'appointments.cancel' => 'Randevu iptali',
            'appointments.delete' => 'İptal edilmiş randevuyu kalıcı olarak silme',
            'appointments.reactivate' => 'İptal edilmiş randevuyu yeniden aktifleştirme',
            'appointments.complete' => 'Randevuyu tamamlama',
            'appointments.scheduling.override' => 'Çakışma istisnası onaylama',
        ],

        'transport' => [
            'transport.drivers.manage' => 'Sürücü tanımlama/düzenleme',
            'transport.vehicles.manage' => 'Araç tanımlama/düzenleme',
            'transport.assignments.manage' => 'Ulaşım görevi planlama',
            'transport.calendar.view' => 'Sürücü takvimini görme',
        ],

        'services' => [
            'services.view' => 'Hizmet kataloğunu görme',
            'services.manage' => 'Hizmet/kategori/fiyat yönetimi',
            'services.lab.manage' => 'Tahlil kataloğu yönetimi',
        ],

        'laboratory' => [
            'lab_orders.view' => 'Laboratuvar taleplerini görme',
            'lab_orders.create' => 'Laboratuvar talebi oluşturma',
            'lab_orders.manage' => 'Laboratuvar talebi yönetimi',
            'specimens.collect' => 'Numune toplama (kan alma)',
            'specimens.print' => 'Barkod etiketi basma',
            'specimens.reprint' => 'Barkod etiketi yeniden basma',
            'specimens.status.manage' => 'Numune durum geçişleri',
        ],

        'finance' => [
            'finance.payments.view' => 'Tahsilatları görme',
            'finance.payments.create' => 'Tahsilat alma',
            'finance.payments.cancel' => 'Tahsilat/ödemeyi ters kayıtla iptal etme',
            'finance.expenses.view' => 'Giderleri görme',
            'finance.expenses.manage' => 'Gider kaydı oluşturma/düzenleme',
            'finance.cash.view' => 'Kasa hareketlerini görme',
            'finance.cash.entries.create' => 'Kasa giriş/çıkış kaydı oluşturma',
            'finance.cash.close' => 'Kasa kapanışı yapma',
            'finance.cash.approve' => 'Kasa kapanışı onaylama',
            'finance.suppliers.manage' => 'Tedarikçi ve firma borçları yönetimi',
            'finance.companies.manage' => 'Şirket tanımlama (fatura şirketleri)',
            'finance.reports.view' => 'Finans raporlarını görme',
        ],

        'attendance' => [
            'attendance.self.clock' => 'Kendi giriş/çıkışını yapma',
            'attendance.manage' => 'Puantaj yönetimi ve düzeltme',
            'attendance.reports.view' => 'Puantaj raporlarını görme',
        ],

        'reports' => [
            'reports.staff.view' => 'Personel performans/iş yükü raporları',
            'reports.staff.view_all' => 'Tüm personellerin raporlarını görme',
            'reports.staff.export' => 'Personel raporlarını Excel/CSV dışa aktarma',
            'reports.patient.export' => 'Hasta raporlarını dışa aktarma',
        ],

        'cms' => [
            'cms.pages.manage' => 'CMS sayfa/bölüm yönetimi',
            'cms.menus.manage' => 'Menü yönetimi',
            'cms.media.manage' => 'Medya kütüphanesi yönetimi',
            'cms.services.manage' => 'Sitedeki hizmet içerikleri yönetimi',
        ],

        'notifications' => [
            'notifications.logs.view' => 'Bildirim gönderim geçmişini görme',
            'notifications.templates.manage' => 'Bildirim şablonları yönetimi',
        ],

        'system' => [
            'settings.manage' => 'Sistem/işletme ayarları yönetimi',
            'audit.view' => 'Audit log görüntüleme',
        ],

        'printing' => [
            'printing.devices.manage' => 'Yazıcı cihazlarını yönetme',
            'printing.jobs.view' => 'Baskı kuyruğunu görüntüleme',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rol → izin eşlemesi (başlangıç rolleri)
    |--------------------------------------------------------------------------
    | `*` = katalogdaki tüm izinler. `super_admin` Gate::before ile zaten
    | tam yetkilidir; yine de açık atanır (denetlenebilirlik).
    */

    'roles' => [
        'super_admin' => ['*'],
        'business_admin' => ['*'],
        'reception' => [
            'patients.view', 'patients.create', 'patients.update',
            'patients.archive', 'patients.contacts.manage',
            'patients.documents.manage',
            'appointments.view', 'appointments.create', 'appointments.update',
            'appointments.cancel', 'appointments.delete', 'appointments.reactivate', 'appointments.complete',
            'transport.calendar.view', 'transport.assignments.manage',
            'services.view',
            'lab_orders.view', 'lab_orders.create',
            'attendance.self.clock',
            'reports.staff.view',
            'finance.cash.entries.create',
        ],
        'phlebotomist' => [
            'patients.view',
            'appointments.view',
            'services.view',
            'lab_orders.view',
            'specimens.collect', 'specimens.print', 'specimens.reprint',
            'specimens.status.manage',
            'printing.jobs.view',
            'attendance.self.clock',
            'reports.staff.view',
            'finance.cash.entries.create',
        ],
        // NOT: Kasa/finans görüntüleme ve yönetimi (tahsilat, gider, rapor,
        // kapanış, cari hesap) yalnızca admin rollerine (business_admin /
        // super_admin) aittir (D-049). Operasyonel personel yalnızca kasa
        // giriş/çıkış kaydı oluşturabilir; kasa bilgilerini göremez (D-067).
        'cashier' => [
            'patients.view',
            'appointments.view',
            'services.view',
            'attendance.self.clock',
            'reports.staff.view',
            'finance.cash.entries.create',
        ],
        'finance_manager' => [
            'patients.view',
            'appointments.view',
            'services.view',
            'reports.patient.export',
            'reports.staff.view', 'reports.staff.export',
            'audit.view',
            'attendance.self.clock',
            'finance.cash.entries.create',
        ],
        'staff' => [
            'patients.view',
            'appointments.view',
            'services.view',
            'attendance.self.clock',
            'reports.staff.view',
            'finance.cash.entries.create',
        ],
        'content_manager' => [
            'cms.pages.manage', 'cms.menus.manage', 'cms.media.manage', 'cms.services.manage',
            'services.view',
        ],
    ],
];
