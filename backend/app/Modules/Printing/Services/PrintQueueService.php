<?php

namespace App\Modules\Printing\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Laboratory\Enums\SpecimenStatus;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Printing\Models\PrinterDevice;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintJobAttempt;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Baskı kuyruğu: iş oluşturma, agent'ın iş alması (claim) ve sonuç bildirimi (ack).
 *
 * Kurallar:
 * - EPL2 payload'ı sunucuda Epl2LabelBuilder ile üretilir.
 * - Claim atomiktir (transaction + lockForUpdate) → aynı iş iki agent'a gitmez.
 * - Ack idempotenttir: nihai durumdaki işe tekrar ack yeni deneme yazmaz.
 * - Baskı hatası kan alma kaydını GERİ ALMAZ; numune durumu değişmez.
 * - Yeniden baskı YENİ iş açar, aynı barkodu kullanır.
 */
class PrintQueueService
{
    public function __construct(
        private readonly Epl2LabelBuilder $builder,
        private readonly AuditService $audit,
    ) {}

    /**
     * Numune etiketi için baskı işi oluşturur. Aktif yazıcı yoksa açıkça
     * "not configured" hatası döner (sessizce başarı gösterme).
     */
    public function enqueueSpecimenLabel(LabSpecimen $specimen, User $actor, ?PrinterDevice $device = null): PrintJob
    {
        $device ??= PrinterDevice::query()->where('is_active', true)->orderBy('id')->first();

        if (! $device) {
            throw ValidationException::withMessages([
                'printer' => ['Yazıcı yapılandırılmadı (not configured). Yönetim panelinden bir yazıcı cihazı tanımlayın.'],
            ]);
        }

        $barcode = $specimen->barcode;

        if (! $barcode) {
            throw ValidationException::withMessages([
                'specimen' => ['Bu numune için aktif barkod bulunamadı.'],
            ]);
        }

        $specimen->loadMissing(['order.patient', 'specimenType']);

        $payload = $this->builder->specimenLabel([
            'barcode_value' => $barcode->barcode_value,
            'patient_name' => $specimen->order?->patient?->full_name,
            'patient_no' => $specimen->order?->patient?->patient_no,
            'specimen_no' => $specimen->specimen_no,
            'specimen_type' => $specimen->specimenType?->name,
            'printed_at' => now()->format('d.m.Y H:i'),
        ]);

        $job = PrintJob::query()->create([
            'printer_device_id' => $device->id,
            'specimen_id' => $specimen->id,
            'print_type' => PrintJob::TYPE_SPECIMEN_LABEL,
            'status' => PrintJob::STATUS_QUEUED,
            'payload' => $payload,
            'barcode_value' => $barcode->barcode_value,
            'created_by' => $actor->id,
        ]);

        $this->audit->record('printing.job.enqueue', $specimen, [
            'print_job_id' => $job->id,
            'barcode_value' => $barcode->barcode_value,
            'printer_device_id' => $device->id,
        ], actor: $actor);

        return $job;
    }

    public function enqueueTestPrint(PrinterDevice $device, User $actor): PrintJob
    {
        $job = PrintJob::query()->create([
            'printer_device_id' => $device->id,
            'specimen_id' => null,
            'print_type' => PrintJob::TYPE_TEST,
            'status' => PrintJob::STATUS_QUEUED,
            'payload' => $this->builder->testLabel($device->name),
            'barcode_value' => null,
            'created_by' => $actor->id,
        ]);

        $this->audit->record('printing.test_print', $device, ['print_job_id' => $job->id], actor: $actor);

        return $job;
    }

    /**
     * Agent işi alır: en eski kuyruk işi kilitlenir ve "claimed" olur.
     */
    public function claim(PrinterDevice $device): ?PrintJob
    {
        return DB::transaction(function () use ($device): ?PrintJob {
            $job = PrintJob::query()
                ->where('printer_device_id', $device->id)
                ->where('status', PrintJob::STATUS_QUEUED)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $job) {
                return null;
            }

            $job->forceFill([
                'status' => PrintJob::STATUS_CLAIMED,
                'claimed_at' => now(),
            ])->save();

            return $job->fresh();
        });
    }

    /**
     * Agent sonucu: başarılıysa numune "printed" olur; başarısızsa iş yeniden
     * kuyruğa döner (max deneme) ve numune ASLA geri alınmaz.
     *
     * @return array{job: PrintJob, already_final: bool}
     */
    public function acknowledge(
        PrintJob $job,
        PrinterDevice $device,
        bool $success,
        ?string $error = null,
        ?string $agentVersion = null,
    ): array {
        return DB::transaction(function () use ($job, $device, $success, $error, $agentVersion): array {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();

            // Idempotent ack: nihai durumdaki iş tekrar işlenmez (mükerrer baskı önlenir).
            if ($fresh->isFinal()) {
                return ['job' => $fresh, 'already_final' => true];
            }

            PrintJobAttempt::query()->create([
                'print_job_id' => $fresh->id,
                'printer_device_id' => $device->id,
                'status' => $success ? 'success' : 'failed',
                'error' => $success ? null : mb_substr((string) $error, 0, 500),
                'agent_version' => $agentVersion,
            ]);

            $attempts = $fresh->attempts_count + 1;

            if ($success) {
                $fresh->forceFill([
                    'status' => PrintJob::STATUS_PRINTED,
                    'attempts_count' => $attempts,
                    'printed_at' => now(),
                    'last_error' => null,
                ])->save();

                $this->markSpecimenPrinted($fresh);
            } else {
                $maxAttempts = (int) config('littclinic.printer.max_attempts', 3);

                $fresh->forceFill([
                    'status' => $attempts >= $maxAttempts ? PrintJob::STATUS_FAILED : PrintJob::STATUS_QUEUED,
                    'attempts_count' => $attempts,
                    'last_error' => mb_substr((string) $error, 0, 500),
                ])->save();
            }

            return ['job' => $fresh->fresh(), 'already_final' => false];
        });
    }

    /**
     * Baskı başarısı numune durumunu etkiler; yalnızca "collected" → "printed".
     * İptal/teslim edilmiş numune veya başarısız baskı kaydı geri almaz.
     */
    private function markSpecimenPrinted(PrintJob $job): void
    {
        if ($job->print_type !== PrintJob::TYPE_SPECIMEN_LABEL || ! $job->specimen) {
            return;
        }

        $specimen = $job->specimen;

        if ($specimen->status === SpecimenStatus::Collected) {
            $specimen->forceFill(['status' => SpecimenStatus::Printed])->save();

            $specimen->statusHistory()->create([
                'from_status' => SpecimenStatus::Collected->value,
                'to_status' => SpecimenStatus::Printed->value,
                'changed_by' => null,
                'reason' => 'Etiket başarıyla basıldı (print job #'.$job->id.')',
            ]);
        }
    }
}
