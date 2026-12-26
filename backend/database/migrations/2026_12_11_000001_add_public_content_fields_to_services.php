<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('slug', 180)->nullable()->unique()->after('code');
            $table->text('short_description')->nullable()->after('description');
            $table->longText('full_description')->nullable()->after('short_description');
            $table->string('featured_image', 500)->nullable()->after('full_description');
            $table->json('gallery')->nullable()->after('featured_image');
            $table->string('seo_title', 200)->nullable()->after('gallery');
            $table->string('seo_description', 320)->nullable()->after('seo_title');
            $table->boolean('is_featured')->default(false)->after('is_active');
            $table->unsignedInteger('sort_order')->default(0)->after('is_featured');
            $table->string('cta_label', 120)->nullable()->after('sort_order');
            $table->string('cta_url', 500)->nullable()->after('cta_label');
        });

        Schema::table('service_categories', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->string('image', 500)->nullable()->after('description');
            $table->unsignedInteger('sort_order')->default(0)->after('image');
        });

        DB::table('services')->orderBy('id')->each(function ($service): void {
            $base = Str::slug($service->name);
            $slug = $base !== '' ? $base : 'hizmet-'.$service->id;
            $suffix = 1;

            while (DB::table('services')->where('slug', $slug)->where('id', '!=', $service->id)->exists()) {
                $slug = $base.'-'.$suffix++;
            }

            DB::table('services')->where('id', $service->id)->update(['slug' => $slug]);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn([
                'slug', 'short_description', 'full_description', 'featured_image', 'gallery',
                'seo_title', 'seo_description', 'is_featured', 'sort_order', 'cta_label', 'cta_url',
            ]);
        });

        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn(['description', 'image', 'sort_order']);
        });
    }
};
