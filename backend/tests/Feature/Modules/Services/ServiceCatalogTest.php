<?php

namespace Tests\Feature\Modules\Services;

use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_admin_can_create_category_and_service(): void
    {
        $this->actingAsRole('business_admin');

        $category = $this->postJson('/api/v1/service-categories', [
            'name' => 'Fizyoterapi',
            'slug' => 'fizyoterapi',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/services', [
            'category_id' => $category['id'],
            'code' => 'FZT-001',
            'name' => 'Fizyoterapi Seansı',
            'duration_minutes' => 45,
            'is_bookable' => true,
        ])->assertCreated()->assertJsonPath('data.category.name', 'Fizyoterapi');
    }

    public function test_service_public_fields_are_saved_and_slug_is_generated(): void
    {
        $this->actingAsRole('business_admin');

        $service = $this->postJson('/api/v1/services', [
            'code' => 'WEB-100',
            'name' => 'Online Diyetisyen',
            'duration_minutes' => 30,
            'short_description' => 'Online beslenme desteği.',
            'full_description' => '<p>Detaylı açıklama.</p>',
            'seo_title' => 'Online Diyetisyen',
            'is_featured' => true,
            'sort_order' => 5,
        ])->assertCreated()->json('data');

        $this->assertSame('online-diyetisyen', $service['slug']);
        $this->assertTrue($service['is_featured']);

        $this->patchJson("/api/v1/services/{$service['id']}", [
            'short_description' => 'Güncellenmiş açıklama.',
            'is_featured' => false,
        ])->assertOk()
            ->assertJsonPath('data.short_description', 'Güncellenmiş açıklama.')
            ->assertJsonPath('data.is_featured', false);
    }

    public function test_service_price_is_stored_as_decimal(): void
    {
        $this->actingAsRole('business_admin');

        $service = Service::query()->create([
            'code' => 'FZT-002',
            'name' => 'Manuel Terapi',
            'duration_minutes' => 30,
        ]);

        $this->postJson("/api/v1/services/{$service->id}/prices", [
            'amount' => 1250.50,
            'currency' => 'TRY',
        ])->assertCreated()->assertJsonPath('data.amount', '1250.50');
    }

    public function test_staff_cannot_manage_catalog(): void
    {
        $this->actingAsRole('staff');

        $this->postJson('/api/v1/services', [
            'code' => 'X',
            'name' => 'Yetkisiz',
            'duration_minutes' => 30,
        ])->assertForbidden();
    }

    public function test_staff_can_view_catalog(): void
    {
        $this->actingAsRole('staff');

        Service::query()->create([
            'code' => 'FZT-003',
            'name' => 'Görünür Hizmet',
            'duration_minutes' => 30,
        ]);

        $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_category_is_listed_with_services(): void
    {
        $this->actingAsRole('reception');

        $category = ServiceCategory::query()->create(['name' => 'Kan Alma', 'slug' => 'kan-alma']);
        Service::query()->create([
            'category_id' => $category->id,
            'code' => 'LAB-001',
            'name' => 'Kan Alma Hizmeti',
            'duration_minutes' => 15,
        ]);

        $this->getJson('/api/v1/service-categories')->assertOk()->assertJsonCount(1, 'data');
    }
}
