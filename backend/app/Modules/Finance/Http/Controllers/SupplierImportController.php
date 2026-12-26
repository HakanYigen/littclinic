<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\Supplier;
use App\Shared\Support\PhoneNormalizer;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Panelden Excel/CSV ile tedarikçi içe aktarma.
 *
 * Dosya tarayıcıda okunur; sunucuya yalnızca satırlar gelir. Aynı isim veya
 * normalize telefona sahip tedarikçi varsa satır atlanır.
 */
class SupplierImportController extends Controller
{
    use AuthorizesRequests;

    public function store(Request $request): JsonResponse
    {
        $this->authorize('finance.suppliers.manage');

        $data = $request->validate([
            'rows' => ['required', 'array', 'max:5000'],
            'rows.*.name' => ['required', 'string', 'max:240'],
            'rows.*.phone' => ['nullable', 'string', 'max:40'],
        ]);

        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($data, &$imported, &$skipped): void {
            foreach ($data['rows'] as $row) {
                $name = trim((string) $row['name']);
                $phone = trim((string) ($row['phone'] ?? ''));

                if ($name === '') {
                    $skipped++;

                    continue;
                }

                $normalized = $phone !== '' ? (PhoneNormalizer::normalize($phone) ?? $phone) : null;

                $query = Supplier::query()->where('name', $name);

                if ($normalized !== null) {
                    $query->orWhere('phone', $normalized);
                }

                if ($query->exists()) {
                    $skipped++;

                    continue;
                }

                Supplier::query()->create([
                    'name' => $name,
                    'phone' => $normalized,
                    'is_active' => true,
                ]);

                $imported++;
            }
        });

        return response()->json(['data' => ['imported' => $imported, 'skipped' => $skipped]]);
    }
}
