<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\OtaLink;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $admin = User::where('login_scope', 'admin')->updateOrCreate(
            ['email' => 'igarashi.m@illuvia-inc.com'],
            [
                'name' => '五十嵐 光範',
                'last_name' => '五十嵐',
                'first_name' => '光範',
                'password' => Hash::make('tortoise@14970'),
                'role' => 'admin',
                'is_active' => true,
                'must_change_password' => false,
                'initial_password_expires_at' => null,
            ]
        );

        User::where('login_scope', 'user')->updateOrCreate(
            ['email' => 'user@example.local'],
            [
                'name' => '田中 太郎',
                'last_name' => '田中',
                'first_name' => '太郎',
                'password' => Hash::make('password'),
                'role' => 'appointment',
                'is_active' => true,
                'must_change_password' => false,
                'initial_password_expires_at' => null,
            ]
        );

        User::where('login_scope', 'user')->updateOrCreate(
            ['email' => 'sales-test@example.local'],
            [
                'name' => 'テスト営業',
                'last_name' => 'テスト',
                'first_name' => '営業',
                'password' => Hash::make('password'),
                'role' => 'sales',
                'is_active' => true,
                'must_change_password' => false,
                'initial_password_expires_at' => null,
            ]
        );

        if (Customer::count() === 0) {
            $customer = Customer::create([
                'registered_at' => now()->subDays(2)->toDateString(),
                'business_name' => 'サンプル体験株式会社',
                'prefecture' => '神奈川県',
                'region' => '神奈川県',
                'area_name' => '横浜店',
                'address' => '神奈川県横浜市中区サンプル1-2-3',
                'website_url' => 'https://example.com',
                'head_office_phone' => '03-0000-0000',
                'public_phone' => '045-000-0000',
                'experience_title' => '横浜まち歩き体験',
                'domestic_otas' => 'じゃらん, 楽天トラベル',
                'ota_count' => 2,
                'monthly_open_days' => 20,
                'request_booking_status' => 'あり',
                'status' => '未対応',
                'owner_id' => $admin->id,
                'next_action_at' => now()->toDateString(),
            ]);

            OtaLink::create(['customer_id' => $customer->id, 'ota_name' => 'じゃらん', 'listing_url' => 'https://www.jalan.net/']);
            OtaLink::create(['customer_id' => $customer->id, 'ota_name' => '楽天トラベル', 'listing_url' => 'https://travel.rakuten.co.jp/']);
        }
    }
}
