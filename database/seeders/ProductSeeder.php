<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    private array $products = [
        ['name' => 'Oil Filter OEM', 'sku' => 'ENG-0001-OF', 'price' => 12.99, 'stock_quantity' => 150, 'category' => 'engine'],
        ['name' => 'Air Filter Premium', 'sku' => 'ENG-0002-AF', 'price' => 18.50, 'stock_quantity' => 120, 'category' => 'engine'],
        ['name' => 'Spark Plug NGK', 'sku' => 'ENG-0003-SP', 'price' => 8.75, 'stock_quantity' => 200, 'category' => 'engine'],
        ['name' => 'Timing Belt Kit', 'sku' => 'ENG-0004-TB', 'price' => 89.00, 'stock_quantity' => 40, 'category' => 'engine'],
        ['name' => 'Brake Pad Set Front', 'sku' => 'BRK-0001-FP', 'price' => 45.00, 'stock_quantity' => 80, 'category' => 'brakes'],
        ['name' => 'Brake Disc Front', 'sku' => 'BRK-0002-FD', 'price' => 65.00, 'stock_quantity' => 60, 'category' => 'brakes'],
        ['name' => 'Brake Fluid DOT4', 'sku' => 'BRK-0003-BF', 'price' => 9.99, 'stock_quantity' => 100, 'category' => 'brakes'],
        ['name' => 'Shock Absorber Front', 'sku' => 'SUS-0001-SA', 'price' => 120.00, 'stock_quantity' => 30, 'category' => 'suspension'],
        ['name' => 'Coil Spring Set', 'sku' => 'SUS-0002-CS', 'price' => 75.00, 'stock_quantity' => 25, 'category' => 'suspension'],
        ['name' => 'Ball Joint Lower', 'sku' => 'SUS-0003-BJ', 'price' => 35.00, 'stock_quantity' => 45, 'category' => 'suspension'],
        ['name' => 'Alternator 90A', 'sku' => 'ELC-0001-AL', 'price' => 180.00, 'stock_quantity' => 20, 'category' => 'electrical'],
        ['name' => 'Starter Motor', 'sku' => 'ELC-0002-SM', 'price' => 140.00, 'stock_quantity' => 15, 'category' => 'electrical'],
        ['name' => 'Battery 60Ah', 'sku' => 'ELC-0003-BT', 'price' => 95.00, 'stock_quantity' => 35, 'category' => 'electrical'],
        ['name' => 'Radiator Coolant 5L', 'sku' => 'COL-0001-RC', 'price' => 22.00, 'stock_quantity' => 70, 'category' => 'cooling'],
        ['name' => 'Thermostat OEM', 'sku' => 'COL-0002-TH', 'price' => 28.00, 'stock_quantity' => 50, 'category' => 'cooling'],
        ['name' => 'Water Pump', 'sku' => 'COL-0003-WP', 'price' => 55.00, 'stock_quantity' => 30, 'category' => 'cooling'],
    ];

    public function run(): void
    {
        foreach ($this->products as $product) {
            Product::firstOrCreate(['sku' => $product['sku']], $product);
        }
    }
}
