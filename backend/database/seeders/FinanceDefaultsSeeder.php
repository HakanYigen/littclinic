<?php

namespace Database\Seeders;

use App\Modules\Finance\Models\CashRegister;
use App\Modules\Finance\Models\ExpenseCategory;
use App\Modules\Finance\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * Finans temel verileri: ödeme yöntemleri (fiziksel nakit etkisi ayrı),
 * tek ortak kasa, temel gider kategorileri. Demo finansal veri seed edilmez.
 */
class FinanceDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['code' => 'cash', 'name' => 'Nakit', 'affects_physical_cash' => true, 'sort_order' => 1],
            ['code' => 'pos', 'name' => 'POS / Kart', 'affects_physical_cash' => false, 'sort_order' => 2],
            ['code' => 'transfer', 'name' => 'Havale / EFT', 'affects_physical_cash' => false, 'sort_order' => 3],
            ['code' => 'other', 'name' => 'Diğer', 'affects_physical_cash' => false, 'sort_order' => 4],
        ];

        foreach ($methods as $method) {
            PaymentMethod::query()->firstOrCreate(['code' => $method['code']], $method + ['is_active' => true]);
        }

        CashRegister::query()->firstOrCreate(
            ['code' => 'main'],
            ['name' => 'Ana Kasa', 'is_active' => true],
        );

        foreach (['Genel Gider', 'Medikal Malzeme', 'Personel', 'Kira', 'Fatura', 'Diğer'] as $name) {
            ExpenseCategory::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
