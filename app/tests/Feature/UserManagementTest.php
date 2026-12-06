<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\DailyCallResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sidebar_links_to_user_management(): void
    {
        $response = $this->actingAs($this->adminUser())->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSeeInOrder(['管理者ユーザー', 'アポインター管理']);
        $response->assertSee(route('admin.user-management.index'), false);
    }

    public function test_user_screen_does_not_show_user_management_link(): void
    {
        Customer::create($this->customerData());

        $response = $this->actingAs($this->salesUser())->get('/opnavi/user/customers');

        $response->assertOk();
        $response->assertDontSee('管理者ユーザー')->assertDontSee('アポインター管理');
    }

    public function test_user_management_page_lists_users_and_add_button(): void
    {
        $admin = $this->adminUser();
        User::factory()->create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'is_active' => true,
        ]);
        User::factory()->create([
            'name' => '一般ユーザー',
            'email' => 'user@example.com',
            'role' => 'member',
            'is_active' => false,
        ]);

        $response = $this->actingAs($admin)->get('/opnavi/admin/user_management');

        $response->assertOk();
        $response->assertSee('<h1>管理者ユーザー</h1>', false);
        $response->assertSee('追加');
        $response->assertSee('data-user-invite-modal', false);
        $response->assertSee(route('admin.user-management.store'), false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="initial_password"', false);
        $response->assertSee('data-user-invite-password', false);
        $response->assertDontSee('data-user-invite-password readonly', false);
        $response->assertSee('最低8文字・英数字混在');
        $response->assertSee('name="role"', false);
        $response->assertDontSee('value="appointment"', false);
        $response->assertDontSee('value="sales"', false);
        $response->assertSee('value="admin"', false);
        $response->assertSee('戻る');
        $response->assertSee('登録');
        $response->assertSee('メールは送信されません。');
        $response->assertSee('管理者');
        $adminActivityUrl = route('admin.user-management.activities', User::where('email', 'admin@example.com')->firstOrFail());
        $response->assertDontSee($adminActivityUrl, false);
        $this->get($adminActivityUrl)->assertRedirect(route('admin.user-management.index'));
        $response->assertSee('admin@example.com');
        $response->assertDontSee('一般ユーザー');
        $response->assertDontSee('user@example.com');
        $response->assertSee('有効');
        $response->assertDontSee('停止中');
        $response->assertDontSee('<th>操作</th>', false);
        $response->assertSee('class="row-action-menu"', false);
        $response->assertSee('初期パスワード再発行');
        $response->assertSee(route('admin.user-management.reissue', User::where('email', 'admin@example.com')->firstOrFail()), false);
        $response->assertSee('data-confirm-submit="admin@example.com の初期パスワードを再発行しますか？"', false);
        $response->assertSee('権限変更');
        $response->assertSee('無効化');
        $response->assertSee(route('admin.user-management.role.edit', User::where('email', 'admin@example.com')->firstOrFail()), false);
        $response->assertDontSee('aria-label="admin@example.com の権限"', false);
        $response->assertSee(route('admin.user-management.deactivate', User::where('email', 'admin@example.com')->firstOrFail()), false);
        $response->assertDontSee(route('admin.user-management.role.edit', $admin), false);
        $response->assertDontSee(route('admin.user-management.deactivate', $admin), false);
        $response->assertDontSee(route('admin.user-management.reissue', $admin), false);
    }

    public function test_admin_can_open_user_activity_status_from_user_management(): void
    {
        Carbon::setTestNow('2026-08-25 15:00:00');

        $admin = $this->adminUser();
        $user = User::factory()->create([
            'name' => '営業ユーザー',
            'email' => 'sales-user@illuvia-inc.com',
            'role' => 'appointment',
        ]);
        $otherUser = User::factory()->create([
            'role' => 'sales',
        ]);
        $customer = Customer::create($this->customerData([
            'business_name' => '架電確認用事業者',
            'owner_id' => $user->id,
        ]));

        Activity::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'rank' => 'A',
            'action_at' => '2026-08-25 14:50:00',
            'status' => 'コール',
            'memo' => '今日登録したメモ',
        ]);
        Activity::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'rank' => 'B',
            'action_at' => '2026-08-24 14:50:00',
            'status' => 'メール',
            'memo' => '今日登録した別メモ',
        ]);
        Activity::create([
            'customer_id' => $customer->id,
            'user_id' => $otherUser->id,
            'rank' => 'A',
            'action_at' => '2026-08-25 14:50:00',
            'status' => 'コール',
            'memo' => '他ユーザーのメモ',
        ]);

        Carbon::setTestNow('2026-08-24 15:00:00');
        Activity::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'rank' => 'C',
            'action_at' => '2026-08-24 14:50:00',
            'status' => 'コール',
            'memo' => '昨日登録したメモ',
        ]);

        DailyCallResult::create([
            'user_id' => $user->id,
            'result_date' => '2026-08-24',
            'total_count' => 7,
            'status_counts' => [
                'コール' => 4,
                'メール' => 3,
            ],
            'confirmed_at' => '2026-08-24 18:00:00',
        ]);
        DailyCallResult::create([
            'user_id' => $otherUser->id,
            'result_date' => '2026-08-24',
            'total_count' => 99,
            'status_counts' => [
                '他ユーザーのステータス' => 99,
            ],
            'confirmed_at' => '2026-08-24 18:00:00',
        ]);

        Carbon::setTestNow('2026-08-25 15:00:00');

        $index = $this->actingAs($admin)->get('/opnavi/admin/appointers');
        $index->assertOk();
        $index->assertSee('href="'.route('admin.user-management.activities', $user).'"', false);

        $response = $this->actingAs($admin)->get(route('admin.user-management.activities', $user));

        $response->assertOk();
        $response->assertSee('架電状況');
        $response->assertSee('営業ユーザー');
        $response->assertSee('sales-user@illuvia-inc.com');
        $response->assertSee('本日の成績');
        $response->assertSee('本日の架電数');
        $response->assertSee('<strong>2</strong>', false);
        $response->assertSeeInOrder(['コール', 'メール']);
        $response->assertSee('data-mypage-refresh', false);
        $response->assertDontSee('本日の成績を確定');
        $response->assertSee('日付ごとの成績');
        $response->assertSee('2026/08/24');
        $response->assertSee('<td>7</td>', false);
        $response->assertDontSee('合計架電数');
        $response->assertDontSee('架電確認用事業者');
        $response->assertDontSee('今日登録したメモ');
        $response->assertDontSee('他ユーザーのステータス');
        $response->assertDontSee('<td>99</td>', false);
    }

    public function test_admin_user_activity_status_validates_the_result_date_range(): void
    {
        $admin = $this->adminUser();
        $user = User::factory()->create([
            'role' => 'sales',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.user-management.activities', [
            'user' => $user,
            'result_from' => '2026-08-25',
            'result_to' => '2026-08-24',
        ]));

        $response->assertSessionHasErrors('result_to');
    }

    public function test_user_creation_displays_credentials_once_without_sending_mail(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->adminUser())->post('/opnavi/admin/user_management', [
            'email' => 'new-user@illuvia-inc.com',
            'initial_password' => 'Passw0rd123',
            'role' => 'sales',
        ]);

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('status', 'ユーザーを追加しました。ログイン情報を本人に共有してください。');

        $user = User::where('email', 'new-user@illuvia-inc.com')->firstOrFail();
        $this->assertSame('new-user@illuvia-inc.com', $user->name);
        $this->assertSame('sales', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull($user->initial_password_expires_at);
        $this->assertTrue($user->initial_password_expires_at->between(now()->addDays(6)->addHours(23), now()->addDays(7)->addMinute()));
        $this->assertTrue(Hash::check('Passw0rd123', $user->password));

        Mail::assertNothingOutgoing();
        $encryptedCredentials = session('user_credentials');
        $this->assertStringNotContainsString('Passw0rd123', $encryptedCredentials);
        $credentials = Crypt::decrypt($encryptedCredentials);
        $this->assertSame('new-user@illuvia-inc.com', $credentials['email']);
        $this->assertSame('Passw0rd123', $credentials['initial_password']);
        $this->assertSame(url('/opnavi/user/login'), $credentials['login_url']);

        $page = $this->get('/opnavi/admin/user_management');
        $page->assertOk();
        $page->assertSee('data-user-credentials-copy', false);
        $page->assertSee('Passw0rd123');
        $page->assertSee($credentials['login_url']);
        $page->assertSee($credentials['expires_at']);
        $page->assertSessionMissing('user_credentials');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $this->get('/opnavi/admin/user_management')
            ->assertDontSee('Passw0rd123')
            ->assertDontSee('data-user-credentials-copy', false);
    }

    public function test_user_invitation_requires_illuvia_email_domain(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->adminUser())->from('/opnavi/admin/user_management')->post('/opnavi/admin/user_management', [
            'email' => 'new-user@example.com',
            'initial_password' => 'Passw0rd123',
            'role' => 'sales',
        ]);

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHasErrors('email');
        $response->assertSessionMissing('_old_input.initial_password');
        $response->assertSessionMissing('user_credentials');
        $this->assertDatabaseMissing('users', ['email' => 'new-user@example.com']);
        Mail::assertNothingSent();

        $page = $this->actingAs($this->adminUser())->get('/opnavi/admin/user_management');

        $page->assertOk();
        $page->assertSee('data-user-invite-modal', false);
        $page->assertDontSee('data-user-invite-modal hidden', false);
    }

    public function test_user_creation_does_not_require_a_configured_mailer(): void
    {
        config(['mail.default' => 'unconfigured-mailer']);

        $response = $this->actingAs($this->adminUser())->post('/opnavi/admin/user_management', [
            'email' => 'no-mail@illuvia-inc.com',
            'initial_password' => 'Passw0rd123',
            'role' => 'admin',
        ]);

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionMissing('error');
        $this->assertDatabaseHas('users', ['email' => 'no-mail@illuvia-inc.com']);
        $this->assertSame(url('/opnavi/admin/login'), Crypt::decrypt(session('user_credentials'))['login_url']);
    }

    public function test_initial_password_can_be_reissued_without_sending_mail(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'reissue-user@illuvia-inc.com',
            'role' => 'sales',
            'password' => Hash::make('Oldpass123'),
            'must_change_password' => false,
            'initial_password_expires_at' => null,
        ]);

        $response = $this->actingAs($this->adminUser())->post(route('admin.user-management.reissue', $user));

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('status', 'reissue-user@illuvia-inc.com の初期パスワードを再発行しました。');

        $user->refresh();
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull($user->initial_password_expires_at);
        $this->assertTrue($user->initial_password_expires_at->between(now()->addDays(6)->addHours(23), now()->addDays(7)->addMinute()));

        Mail::assertNothingOutgoing();
        $credentials = Crypt::decrypt(session('user_credentials'));
        $this->assertSame($user->email, $credentials['email']);
        $this->assertSame(12, strlen($credentials['initial_password']));
        $this->assertMatchesRegularExpression('/[a-zA-Z]/', $credentials['initial_password']);
        $this->assertMatchesRegularExpression('/[0-9]/', $credentials['initial_password']);
        $this->assertTrue(Hash::check($credentials['initial_password'], $user->password));
        $this->assertFalse(Hash::check('Oldpass123', $user->password));
        $this->assertSame(url('/opnavi/user/login'), $credentials['login_url']);

        $this->get('/opnavi/admin/user_management')->assertSee($credentials['initial_password']);
        $this->get('/opnavi/admin/user_management')->assertDontSee($credentials['initial_password']);
    }

    public function test_initial_password_reissue_does_not_require_a_configured_mailer(): void
    {
        $user = User::factory()->create([
            'email' => 'reissue-failed@illuvia-inc.com',
            'role' => 'admin',
            'password' => Hash::make('Oldpass123'),
            'must_change_password' => false,
            'initial_password_expires_at' => null,
        ]);
        config(['mail.default' => 'unconfigured-mailer']);

        $response = $this->actingAs($this->adminUser())->post(route('admin.user-management.reissue', $user));

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionMissing('error');

        $user->refresh();
        $credentials = Crypt::decrypt(session('user_credentials'));
        $this->assertTrue(Hash::check($credentials['initial_password'], $user->password));
        $this->assertSame(url('/opnavi/admin/login'), $credentials['login_url']);
    }

    public function test_failed_user_creation_does_not_expose_credentials(): void
    {
        $admin = $this->adminUser();
        User::creating(function () {
            throw new RuntimeException('database failed');
        });

        $response = $this->actingAs($admin)->post('/opnavi/admin/user_management', [
            'email' => 'failed-user@illuvia-inc.com',
            'initial_password' => 'Passw0rd123',
            'role' => 'sales',
        ]);

        $response->assertSessionHas('error', 'ユーザーの追加に失敗しました。時間をおいて再度お試しください。');
        $response->assertSessionHas('open_user_invite', true);
        $response->assertSessionMissing('user_credentials');
        $response->assertSessionMissing('_old_input.initial_password');
        $this->assertDatabaseMissing('users', ['email' => 'failed-user@illuvia-inc.com']);
    }

    public function test_failed_reissue_preserves_the_previous_password(): void
    {
        $user = $this->salesUser();
        $admin = $this->adminUser();
        $originalPassword = $user->password;
        User::updating(function () {
            throw new RuntimeException('database failed');
        });

        $response = $this->actingAs($admin)->post(route('admin.user-management.reissue', $user));

        $response->assertSessionHas('error', '初期パスワードの再発行に失敗しました。時間をおいて再度お試しください。');
        $response->assertSessionMissing('user_credentials');
        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertFalse($user->fresh()->must_change_password);
    }

    public function test_admin_cannot_reissue_own_password_and_lose_access_to_credentials(): void
    {
        $admin = $this->adminUser();
        $originalPassword = $admin->password;

        $this->actingAs($admin)->post(route('admin.user-management.reissue', $admin))
            ->assertSessionHas('error', '自分自身の初期パスワードは再発行できません。パスワード変更をご利用ください。')
            ->assertSessionMissing('user_credentials');

        $this->assertSame($originalPassword, $admin->fresh()->password);
        $this->assertFalse($admin->fresh()->must_change_password);
    }

    public function test_admin_can_change_user_role(): void
    {
        $user = User::factory()->create([
            'email' => 'role-user@illuvia-inc.com',
            'role' => 'sales',
        ]);

        $response = $this->actingAs($this->adminUser())->patch(route('admin.user-management.role', $user), [
            'role' => 'admin',
        ]);

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('status', 'role-user@illuvia-inc.com の権限を変更しました。');

        $user->refresh();
        $this->assertSame('admin', $user->role);
    }

    public function test_admin_can_open_user_role_edit_page(): void
    {
        $user = User::factory()->create([
            'email' => 'role-edit-user@illuvia-inc.com',
            'role' => 'sales',
        ]);

        $response = $this->actingAs($this->adminUser())->get(route('admin.user-management.role.edit', $user));

        $response->assertOk();
        $response->assertSee('権限変更');
        $response->assertSee('role-edit-user@illuvia-inc.com');
        $response->assertSee('name="role"', false);
        $response->assertSee('適用');
        $response->assertSee(route('admin.user-management.role', $user), false);
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->patch(route('admin.user-management.role', $admin), [
            'role' => 'sales',
        ]);

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('error', '自分自身の権限は変更できません。');

        $admin->refresh();
        $this->assertSame('admin', $admin->role);
    }

    public function test_admin_cannot_open_own_role_edit_page(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->get(route('admin.user-management.role.edit', $admin));

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('error', '自分自身の権限は変更できません。');
    }

    public function test_admin_can_deactivate_user(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive-user@illuvia-inc.com',
            'role' => 'sales',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminUser())->patch(route('admin.user-management.deactivate', $user));

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('status', 'inactive-user@illuvia-inc.com を無効化しました。');

        $user->refresh();
        $this->assertFalse($user->is_active);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->patch(route('admin.user-management.deactivate', $admin));

        $response->assertRedirect('/opnavi/admin/user_management');
        $response->assertSessionHas('error', '自分自身は無効化できません。');

        $admin->refresh();
        $this->assertTrue($admin->is_active);
    }

    private function customerData(array $overrides = []): array
    {
        return array_merge([
            'registered_at' => '2026-07-20',
            'business_name' => 'サンプル事業者',
            'prefecture' => '埼玉県',
            'region' => '埼玉県',
            'area_name' => 'さいたま店',
            'address' => '埼玉県さいたま市サンプル1-2-3',
            'experience_title' => '陶芸体験',
            'domestic_otas' => 'じゃらん',
            'ota_count' => 1,
            'monthly_open_days' => 20,
            'request_booking_status' => 'あり',
            'status' => '未対応',
        ], $overrides);
    }

    private function adminUser(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    private function salesUser(): User
    {
        return User::factory()->create([
            'role' => 'sales',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }
}
