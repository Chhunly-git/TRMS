<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SystemAdminSeeder extends Seeder
{
    /**
     * បង្កើតគណនី System Admin ដាច់ដោយឡែក និងញែកគណនីមន្ត្រី/ថ្នាក់ដឹកនាំ (USER) ឱ្យស្អាត
     */
    public function run(): void
    {
        $adminEmail = 'info@trustregulator.gov.kh';

        $admin = User::updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'អ្នកគ្រប់គ្រងប្រព័ន្ធ',
                'name_kh' => 'អ្នកគ្រប់គ្រងប្រព័ន្ធ',
                'name_en' => 'System Administrator',
                'password' => Hash::make('88889999'),
                'level' => 'ADMIN',
                'status' => 'ENABLED',
                'officer_status' => 'ACTIVE',
                'employee_type' => 'OTHER',
                'department_id' => null,
                'office_id' => null,
                'position_id' => null,
                'employee_code' => null,
                'mef_card_number' => null,
                'permissions' => null,
                'email_verified_at' => now(),
            ]
        );

        // ប្តូរគណនីមន្ត្រី/អគ្គនាយកចាស់ (id=1 / sokdara@gmail.com) ដែលមានតួនាទីពិតប្រាកដ ពី ADMIN ទៅ USER
        $dg = User::where('email', 'sokdara@gmail.com')->first();
        if ($dg && $dg->isAdminAccount() && $dg->position_id !== null) {
            $dg->level = 'USER';
            $dg->save();
            $dg->tokens()->delete();
        }

        $this->command?->info("System Admin ready: #{$admin->id} ({$admin->email})");
    }
}
