<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Services\Http\Requests\ServicePriceStoreRequest;
use App\Modules\Services\Http\Requests\ServiceStoreRequest;
use App\Modules\Services\Http\Requests\ServiceUpdateRequest;
use App\Modules\Services\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class ServiceController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Service::query()
            ->with(['category:id,name,slug'])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($search = $request->string('q')->toString()) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        if ($request->query('active') !== null) {
            $query->where('is_active', (bool) $request->query('active'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function show(Request $request, Service $service): JsonResponse
    {
        return response()->json([
            'data' => $service->load(['category:id,name', 'prices']),
        ]);
    }

    public function store(ServiceStoreRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? null, $data['name']);

        $service = Service::query()->create($data);

        $this->audit->record('services.create', $service, ['code' => $service->code], actor: $request->user());

        return response()->json(['data' => $service->load('category')], 201);
    }

    public function update(ServiceUpdateRequest $request, Service $service): JsonResponse
    {
        $data = $request->validated();

        if (array_key_exists('slug', $data) && blank($data['slug'])) {
            $data['slug'] = $this->uniqueSlug(null, $data['name'] ?? $service->name, $service->id);
        }

        $service->update($data);

        $this->audit->record('services.update', $service, ['code' => $service->code], actor: $request->user());

        return response()->json(['data' => $service->fresh('category')]);
    }

    public function storePrice(ServicePriceStoreRequest $request, Service $service): JsonResponse
    {
        $price = $service->prices()->create($request->validated());

        $this->audit->record('services.price.create', $service, [
            'amount' => $price->amount,
            'currency' => $price->currency,
        ], actor: $request->user());

        return response()->json(['data' => $price], 201);
    }

    private function uniqueSlug(?string $slug, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($slug ?: $name) ?: 'hizmet';
        $candidate = $base;
        $suffix = 1;

        while (Service::query()
            ->where('slug', $candidate)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
