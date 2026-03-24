<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $customers = [
            ['name' => 'Ivan Petrov', 'email' => 'ivan.petrov@example.com', 'phone' => '+7-900-111-22-33'],
            ['name' => 'Maria Sidorova', 'email' => 'maria.sidorova@example.com', 'phone' => '+7-900-222-33-44'],
            ['name' => 'Alexey Ivanov', 'email' => 'alexey.ivanov@example.com', 'phone' => '+7-900-333-44-55'],
            ['name' => 'Olga Kuznetsova', 'email' => 'olga.kuznetsova@example.com', 'phone' => '+7-900-444-55-66'],
            ['name' => 'Dmitry Smirnov', 'email' => 'dmitry.smirnov@example.com', 'phone' => '+7-900-555-66-77'],
        ];

        foreach ($customers as $customer) {
            Customer::firstOrCreate(['email' => $customer['email']], $customer);
        }
    }
}
