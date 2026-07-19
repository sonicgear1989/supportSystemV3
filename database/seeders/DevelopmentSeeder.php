<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Database\Seeder;

class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'admin',
            'name' => 'Operations Admin',
            'email' => 'admin@example.test',
        ]);

        $engineers = User::factory()->count(2)->create();
        $group = CustomerGroup::factory()->create(['name' => 'Managed customers']);

        Customer::factory()->count(6)->for($group, 'group')->create()->each(function (Customer $customer) use ($admin, $engineers): void {
            Contact::factory()->default()->for($customer)->create();
            Contact::factory()->for($customer)->create();
            $customer->notes()->create([
                'body' => 'Development-only operational context.',
                'created_by' => $admin->getKey(),
                'updated_by' => $admin->getKey(),
            ]);
            $customer->coverageEngineers()->attach($engineers->random()->getKey(), [
                'public_id' => (string) str()->ulid(),
                'assigned_by' => $admin->getKey(),
            ]);
        });
    }
}
