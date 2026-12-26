<?php

namespace App\Modules\Audit\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Patients\Models\Patient;

/**
 * Audit kayıtlarını kullanıcı arayüzünde okunabilir etiketlere çevirir.
 */
class AuditEventPresenter
{
    public function actionLabel(string $action): string
    {
        $labels = [
            'patients.create' => 'Hasta oluşturuldu',
            'patients.update' => 'Hasta bilgileri güncellendi',
            'patients.archive' => 'Hasta arşivlendi',
            'patients.restriction.update' => 'Hasta işlem durumu güncellendi',
            'patients.delete' => 'Hasta silindi',
            'patients.contact.create' => 'İletişim kaydı eklendi',
            'patients.contact.update' => 'İletişim kaydı güncellendi',
            'patients.contact.make_primary' => 'Birincil iletişim değiştirildi',
            'patients.contact.deactivate' => 'İletişim kaydı kapatıldı',
            'appointments.create' => 'Randevu oluşturuldu',
            'appointments.bulk_create' => 'Toplu randevu oluşturuldu',
            'appointments.update' => 'Randevu güncellendi',
            'appointments.cancel' => 'Randevu iptal edildi',
            'appointments.delete' => 'Randevu silindi',
            'appointments.reactivate' => 'Randevu yeniden açıldı',
            'appointments.conflict_override' => 'Randevu çakışması onaylandı',
            'transport.plan' => 'Ulaşım planlandı',
            'transport.conflict_override' => 'Ulaşım çakışması onaylandı',
            'laboratory.order.create' => 'Laboratuvar talebi oluşturuldu',
            'laboratory.order.cancel' => 'Laboratuvar talebi iptal edildi',
            'laboratory.specimen.create' => 'Numune oluşturuldu',
            'laboratory.specimen.collect' => 'Numune toplandı',
            'laboratory.specimen.reprint' => 'Numune etiketi yeniden basıldı',
            'printing.job.enqueue' => 'Etiket baskı kuyruğuna eklendi',
            'finance.patient_invoice.create' => 'Hasta faturası oluşturuldu',
            'finance.patient_payment.create' => 'Ödeme alındı',
            'finance.patient_payment.cancel' => 'Ödeme iptal edildi',
            'finance.cash.entry.create' => 'Kasa giriş/çıkış kaydı oluşturuldu',
            'users.employee.link' => 'Kullanıcı personel kaydına bağlandı',
            'users.employee.unlink' => 'Kullanıcının personel bağlantısı kaldırıldı',
            'reports.staff.profile_update' => 'Personel profili güncellendi',
            'reports.staff.create' => 'Personel kaydı oluşturuldu',
            'reports.staff.delete' => 'Personel kaydı silindi',
            'attendance.clock_in' => 'Giriş kaydedildi',
            'attendance.clock_out' => 'Çıkış kaydedildi',
            'attendance.correction.request' => 'Puantaj düzeltme talebi',
            'attendance.correction.approve' => 'Puantaj düzeltmesi onaylandı',
            'attendance.correction.reject' => 'Puantaj düzeltmesi reddedildi',
            'auth.login' => 'Giriş yapıldı',
            'auth.logout' => 'Çıkış yapıldı',
            'reminder.create' => 'Hatırlatıcı oluşturuldu',
            'reminder.delete' => 'Hatırlatıcı silindi',
        ];

        if (isset($labels[$action])) {
            return $labels[$action];
        }

        if (str_starts_with($action, 'appointments.status.')) {
            return 'Randevu durumu: '.str_replace('appointments.status.', '', $action);
        }

        if (str_starts_with($action, 'transport.')) {
            return 'Ulaşım: '.str_replace('transport.', '', $action);
        }

        return $action;
    }

    public function subjectLabel(?string $type): ?string
    {
        return match ($type) {
            Patient::class => 'Hasta',
            Appointment::class => 'Randevu',
            LabOrder::class => 'Laboratuvar talebi',
            LabSpecimen::class => 'Numune',
            PatientInvoice::class => 'Hasta faturası',
            PatientPayment::class => 'Ödeme',
            default => $type ? class_basename($type) : null,
        };
    }
}
