<?php

namespace Database\Seeders;

use App\Models\SheetSource;
use App\Models\SheetTab;
use Illuminate\Database\Seeder;

class SyncConfigSeeder extends Seeder
{
    public function run(): void
    {
        // Shop A: Sales tab -> sales table
        $shopA = SheetSource::create([
            'name' => 'Shop A',
            'spreadsheet_id' => config('services.google.demo_sheet_a'),
        ]);
        $salesA = $shopA->tabs()->create(['tab_name' => 'Sales']);
        $this->map($salesA, 'sales', [
            'date'         => ['date', 'date'],
            'product_name' => ['name', 'string'],
            'price'        => ['product_price', 'decimal'],
            'amount'       => ['amount', 'integer'],
        ]);

        // Shop B: different column order and names; one tab feeds two tables
        $shopB = SheetSource::create([
            'name' => 'Shop B',
            'spreadsheet_id' => config('services.google.demo_sheet_b'),
        ]);
        $salesB = $shopB->tabs()->create(['tab_name' => 'Sales']);
        $this->map($salesB, 'sales', [
            'date'    => ['date', 'date'],
            'product' => ['name', 'string'],
            'price'   => ['product_price', 'decimal'],
            'amount'  => ['amount', 'integer'],
        ]);
        $this->map($salesB, 'regional_sales', [
            'date'   => ['sale_date', 'date'],
            'region' => ['region', 'string'],
            'amount' => ['amount', 'integer'],
        ]);

        $customersB = $shopB->tabs()->create(['tab_name' => 'Customers']);
        $this->map($customersB, 'customers', [
            'name'  => ['name', 'string'],
            'email' => ['email', 'string'],
            'city'  => ['city', 'string'],
        ]);
    }

    /** @param array<string, array{0: string, 1: string}> $columns  source => [target, type] */
    private function map(SheetTab $tab, string $table, array $columns): void
    {
        $mapping = $tab->tableMappings()->create(['target_table' => $table]);

        foreach ($columns as $source => [$target, $type]) {
            $mapping->columnMappings()->create([
                'source_column' => $source,
                'target_column' => $target,
                'data_type'     => $type,
            ]);
        }
    }
}