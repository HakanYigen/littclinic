<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Patients\Services\PatientService;
use App\Shared\Support\PhoneNormalizer;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Panelden Excel/CSV ile hasta içe aktarma.
 *
 * Dosya tarayıcıda okunur; sunucuya yalnızca normalize edilmiş satırlar gelir.
 * Aynı normalize telefona sahip aktif hasta varsa satır atlanır.
 */
class PatientImportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PatientService $patients) {}

    public function store(Request $request): JsonResponse
    {
        $this->authorize('patients.create');

        $data = $request->validate([
            'rows' => ['required', 'array', 'max:5000'],
            'rows.*.name' => ['required', 'string', 'max:240'],
            'rows.*.phone' => ['nullable', 'string', 'max:40'],
        ]);

        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($data, $request, &$imported, &$skipped): void {
            foreach ($data['rows'] as $row) {
                $name = trim((string) $row['name']);
                $phone = trim((string) ($row['phone'] ?? ''));

                if ($name === '') {
                    $skipped++;

                    continue;
                }

                $normalized = $phone !== '' ? PhoneNormalizer::normalize($phone) : null;

                if ($normalized !== null && $this->patients->findActiveByPhone($normalized)) {
                    $skipped++;

                    continue;
                }

                [$firstName, $lastName] = $this->splitName($name);

                $this->patients->create([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $normalized,
                ], $request->user());

                $imported++;
            }
        });

        return response()->json(['data' => ['imported' => $imported, 'skipped' => $skipped]]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', $name) ?: [];
        $firstName = (string) array_shift($parts);
        $lastName = implode(' ', $parts);

        return [$firstName, $lastName];
    }
}
