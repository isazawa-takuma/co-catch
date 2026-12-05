<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->adminUser());
    }

    public function test_customers_can_be_filtered_by_region_and_owner(): void
    {
        $owner = User::factory()->create(['name' => '砂澤', 'is_active' => true]);
        $otherOwner = User::factory()->create(['name' => '荒', 'is_active' => true]);

        Customer::create($this->customerData([
            'business_name' => '対象事業者',
            'region' => '埼玉県',
            'owner_id' => $owner->id,
        ]));
        Customer::create($this->customerData([
            'business_name' => '対象外事業者',
            'region' => '神奈川県',
            'owner_id' => $otherOwner->id,
        ]));

        $response = $this->get('/opnavi/admin/customers?region=埼玉県&owner_id='.$owner->id);

        $response->assertOk();
        $response->assertSee('対象事業者');
        $response->assertDontSee('対象外事業者');
    }

    public function test_customers_can_be_filtered_by_sales_memo_keyword(): void
    {
        Customer::create($this->customerData([
            'business_name' => 'メモ検索対象',
            'sales_memo' => '次回は資料送付について確認する',
        ]));
        Customer::create($this->customerData([
            'business_name' => 'メモ検索対象外',
            'address' => '埼玉県川口市1-2-3',
            'sales_memo' => '通常の営業メモ',
        ]));

        $response = $this->get('/opnavi/admin/customers?keyword=資料送付');

        $response->assertOk();
        $response->assertSee('メモ検索対象');
        $response->assertDontSee('メモ検索対象外');
    }

    public function test_customers_can_be_filtered_by_phone_keyword(): void
    {
        Customer::create($this->customerData([
            'business_name' => '電話検索対象',
            'public_phone' => '050-7109-1331',
        ]));
        Customer::create($this->customerData([
            'business_name' => '電話検索対象外',
            'address' => '埼玉県川口市1-2-3',
            'public_phone' => '050-9999-9999',
        ]));

        foreach (['050-7109-1331', '05071091331', '050 7109 1331', '7109', '71091331'] as $keyword) {
            $response = $this->get('/opnavi/admin/customers?keyword='.urlencode($keyword));

            $response->assertOk();
            $response->assertSee('電話検索対象');
            $response->assertDontSee('電話検索対象外');
        }
    }

    public function test_phone_search_supports_exact_prefix_and_middle_matches(): void
    {
        Customer::create($this->customerData([
            'business_name' => '本社電話検索対象',
            'head_office_phone' => '03-1234-5678',
        ]));
        Customer::create($this->customerData([
            'business_name' => '公開電話検索対象',
            'address' => '埼玉県川口市1-2-3',
            'public_phone' => '050 7109 1331',
        ]));
        Customer::create($this->customerData([
            'business_name' => '担当電話検索対象',
            'address' => '埼玉県川口市4-5-6',
            'contact_phone' => '090-2222-3333',
        ]));

        $cases = [
            '0312345678' => '本社電話検索対象',
            '03-1234' => '本社電話検索対象',
            '123456' => '本社電話検索対象',
            '05071091331' => '公開電話検索対象',
            '050-7109' => '公開電話検索対象',
            '71091331' => '公開電話検索対象',
            '09022223333' => '担当電話検索対象',
            '090 2222' => '担当電話検索対象',
            '222233' => '担当電話検索対象',
        ];

        foreach ($cases as $keyword => $expectedBusinessName) {
            $response = $this->get('/opnavi/admin/customers?keyword='.urlencode($keyword));

            $response->assertOk();
            $response->assertSee($expectedBusinessName);
        }
    }

    public function test_phone_search_index_is_synced_when_customer_phone_changes(): void
    {
        $customer = Customer::create($this->customerData([
            'business_name' => '電話更新検索対象',
            'public_phone' => '050-7109-1331',
        ]));

        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $customer->id,
            'public_phone_normalized' => '05071091331',
        ]);
        $this->assertDatabaseHas('opnavi_customer_phone_indexes', [
            'customer_id' => $customer->id,
            'phone_column' => 'public_phone',
            'phone_token' => '7109',
        ]);

        $customer->update(['public_phone' => '03-1234-5678']);

        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $customer->id,
            'public_phone_normalized' => '0312345678',
        ]);
        $this->assertDatabaseMissing('opnavi_customer_phone_indexes', [
            'customer_id' => $customer->id,
            'phone_column' => 'public_phone',
            'phone_token' => '7109',
        ]);
        $this->assertDatabaseHas('opnavi_customer_phone_indexes', [
            'customer_id' => $customer->id,
            'phone_column' => 'public_phone',
            'phone_token' => '123456',
        ]);
    }

    public function test_keyword_search_uses_and_for_space_separated_terms(): void
    {
        Customer::create($this->customerData([
            'business_name' => '複数キーワード検索対象',
            'address' => '東京都渋谷区1-2-3',
            'sales_memo' => '次回は資料送付について確認する',
        ]));
        Customer::create($this->customerData([
            'business_name' => '住所だけ一致',
            'address' => '東京都渋谷区4-5-6',
            'sales_memo' => '通常の営業メモ',
        ]));
        Customer::create($this->customerData([
            'business_name' => 'メモだけ一致',
            'address' => '大阪府大阪市1-2-3',
            'sales_memo' => '次回は資料送付について確認する',
        ]));

        $response = $this->get('/opnavi/admin/customers?keyword='.urlencode('東京都 資料送付'));

        $response->assertOk();
        $response->assertSee('複数キーワード検索対象');
        $response->assertDontSee('住所だけ一致');
        $response->assertDontSee('メモだけ一致');
    }

    public function test_experience_title_is_not_in_keyword_search_targets(): void
    {
        Customer::create($this->customerData([
            'business_name' => '体験内容だけ一致',
            'experience_title' => '陶芸ろくろ体験',
        ]));

        $response = $this->get('/opnavi/admin/customers?keyword=ろくろ');

        $response->assertOk();
        $response->assertDontSee('体験内容だけ一致');
    }

    public function test_next_action_date_range_filters_with_rank_and_keyword(): void
    {
        $user = User::factory()->create(['name' => '砂澤', 'is_active' => true]);
        $target = Customer::create($this->customerData([
            'business_name' => '期間内の対象顧客',
            'sales_memo' => '再架電予定',
            'next_action_at' => '2026-08-20 10:00:00',
        ]));
        Activity::create([
            'customer_id' => $target->id,
            'action_at' => '2026-08-18 10:00:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'status' => 'コール',
            'memo' => '対象履歴',
        ]);

        $outsideRange = Customer::create($this->customerData([
            'business_name' => '期間外の顧客',
            'sales_memo' => '再架電予定',
            'next_action_at' => '2026-08-25 10:00:00',
            'address' => '埼玉県さいたま市2-2-2',
        ]));
        Activity::create([
            'customer_id' => $outsideRange->id,
            'action_at' => '2026-08-18 10:00:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'status' => 'コール',
            'memo' => '期間外履歴',
        ]);

        $differentRank = Customer::create($this->customerData([
            'business_name' => 'Rank違い顧客',
            'sales_memo' => '再架電予定',
            'next_action_at' => '2026-08-20 11:00:00',
            'address' => '埼玉県さいたま市3-3-3',
        ]));
        Activity::create([
            'customer_id' => $differentRank->id,
            'action_at' => '2026-08-18 10:00:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'status' => 'コール',
            'memo' => '古いRank履歴',
        ]);
        Activity::create([
            'customer_id' => $differentRank->id,
            'action_at' => '2026-08-19 10:00:00',
            'user_id' => $user->id,
            'rank' => 'B',
            'status' => '対応',
            'memo' => '最新Rank履歴',
        ]);

        $response = $this->get('/opnavi/admin/customers?next_action_from=2026-08-19&next_action_to=2026-08-21&rank=A&keyword='.urlencode('再架電'));

        $response->assertOk();
        $response->assertSee('期間内の対象顧客');
        $response->assertDontSee('期間外の顧客');
        $response->assertDontSee('Rank違い顧客');
    }

    public function test_customers_can_be_filtered_by_latest_activity_contact_person_presence(): void
    {
        $user = User::factory()->create(['name' => '砂澤', 'is_active' => true]);
        $filled = Customer::create($this->customerData([
            'business_name' => '最新履歴担当者あり',
        ]));
        Activity::create([
            'customer_id' => $filled->id,
            'action_at' => '2026-08-18 10:00:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'contact_person' => '山田',
            'status' => 'コール',
            'memo' => '担当者あり',
        ]);

        $blank = Customer::create($this->customerData([
            'business_name' => '最新履歴担当者なし',
            'address' => '埼玉県さいたま市2-2-2',
        ]));
        Activity::create([
            'customer_id' => $blank->id,
            'action_at' => '2026-08-18 10:00:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'contact_person' => '佐藤',
            'status' => 'コール',
            'memo' => '古い担当者あり',
        ]);
        Activity::create([
            'customer_id' => $blank->id,
            'action_at' => '2026-08-19 10:00:00',
            'user_id' => $user->id,
            'rank' => 'B',
            'contact_person' => '',
            'status' => '対応',
            'memo' => '最新担当者なし',
        ]);

        Customer::create($this->customerData([
            'business_name' => '履歴なし顧客',
            'address' => '埼玉県さいたま市3-3-3',
        ]));

        $response = $this->get('/opnavi/admin/customers?activity_contact_person=filled');

        $response->assertOk();
        $response->assertSee('最新履歴担当者あり');
        $response->assertDontSee('最新履歴担当者なし');
        $response->assertDontSee('履歴なし顧客');

        $response = $this->get('/opnavi/admin/customers?activity_contact_person=blank');

        $response->assertOk();
        $response->assertDontSee('最新履歴担当者あり');
        $response->assertSee('最新履歴担当者なし');
        $response->assertSee('履歴なし顧客');
    }

    public function test_customer_search_form_hides_region_filter_and_chip_buttons(): void
    {
        Customer::create($this->customerData());

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSee('期間');
        $response->assertSee('事業者名・電話番号・住所・営業メモ');
        $response->assertSee('name="next_action_from"', false);
        $response->assertSee('name="next_action_to"', false);
        $response->assertSee('id="search-next-action-from-calendar"', false);
        $response->assertSee('id="search-next-action-to-calendar"', false);
        $response->assertSee('aria-label="開始日を選択"', false);
        $response->assertSee('aria-label="終了日を選択"', false);
        $response->assertDontSee('type="date"', false);
        $response->assertDontSee('当日対応');
        $response->assertDontSee('today_action=1', false);
        $response->assertDontSee('name="region"', false);
        $response->assertDontSee('class="chips"', false);
        $response->assertDontSee('chip=not_started', false);
        $response->assertDontSee('chip=today', false);
        $response->assertDontSee('chip=overdue', false);
        $response->assertDontSee('name="sort_by"', false);
        $response->assertDontSee('name="sort_order"', false);
        $response->assertDontSee('name="status"', false);
        $response->assertSee('Rank');
        $response->assertSee('name="rank"', false);
        $response->assertSee('相手担当者');
        $response->assertSee('name="activity_contact_person"', false);
        $response->assertSee('<option value="filled"', false);
        $response->assertSee('<option value="blank"', false);
        $response->assertSee('name="per_page"', false);
        $response->assertSee('aria-label="表示件数"', false);
    }

    public function test_customer_search_form_shows_rank_options(): void
    {
        Customer::create($this->customerData());

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        foreach (Activity::RANKS as $rank) {
            $response->assertSee('<option value="'.$rank.'"', false);
        }
    }

    public function test_customer_table_headers_show_sort_links(): void
    {
        $owner = User::factory()->create(['name' => '砂澤', 'is_active' => true]);
        Customer::create($this->customerData([
            'business_name' => '陶芸の事業者',
            'owner_id' => $owner->id,
        ]));

        $response = $this->get('/opnavi/admin/customers?keyword=陶芸&owner_id='.$owner->id.'&per_page=50');

        $response->assertOk();
        $response->assertSee('掲載OTA数');
        $response->assertSee('最終アクション');
        $response->assertSee('次回アクション');
        $response->assertDontSee('class="sortable-header is-sorted"', false);
        $response->assertSee('<span class="sortable-header__arrows" aria-hidden="true">↑↓</span>', false);
        $response->assertSee('sort_by=ota_count&amp;sort_order=asc', false);
        $response->assertSee('sort_by=last_action_at&amp;sort_order=asc', false);
        $response->assertSee('sort_by=next_action_at&amp;sort_order=asc', false);
        $response->assertSee('keyword=%E9%99%B6%E8%8A%B8', false);

        $response = $this->get('/opnavi/admin/customers?sort_by=ota_count&sort_order=asc');

        $response->assertOk();
        $response->assertSee('掲載OTA数');
        $response->assertSee('<span class="sortable-header__arrows" aria-hidden="true">↑</span>', false);
        $response->assertSee('sort_by=ota_count&amp;sort_order=desc', false);

        $response = $this->get('/opnavi/admin/customers?keyword=陶芸&sort_by=ota_count&sort_order=desc');

        $response->assertOk();
        $response->assertSee('<span class="sortable-header__arrows" aria-hidden="true">↓</span>', false);
        $response->assertSee('href="http://localhost:8080/opnavi/admin/customers?keyword=%E9%99%B6%E8%8A%B8"', false);
    }

    public function test_customer_list_next_action_is_readonly_datetime_text(): void
    {
        Customer::create($this->customerData([
            'business_name' => '次回アクション表示対象',
            'next_action_at' => '2026-07-23 14:30:00',
        ]));

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSee('2026/07/23 14:30');
        $response->assertDontSee('name="next_action_at"', false);
        $response->assertDontSee('data-submit-on-apply="true"', false);
        $response->assertDontSee('next-action-calendar-', false);
    }

    public function test_inline_owner_update_returns_to_customer_list(): void
    {
        $owner = User::factory()->create(['name' => '砂澤', 'role' => 'appointment', 'is_active' => true]);
        $customer = Customer::create($this->customerData(['owner_id' => null]));
        $redirectTo = url('/opnavi/admin/customers?region=埼玉県&owner_id='.$owner->id);

        $response = $this->patch('/opnavi/admin/customers/'.$customer->id, [
            'owner_id' => $owner->id,
            'redirect_to' => $redirectTo,
        ]);

        $response->assertRedirect($redirectTo);
        $response->assertSessionHas('status', '保存しました');
        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $customer->id,
            'owner_id' => $owner->id,
        ]);
    }

    public function test_detail_call_owner_choices_preserve_legacy_owner_until_reassigned(): void
    {
        $legacy = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $eligible = User::factory()->create(['role' => 'appointment', 'is_active' => true]);
        $inactive = User::factory()->create(['role' => 'appointment', 'is_active' => false]);
        $customer = Customer::create($this->customerData(['owner_id' => $legacy->id]));
        $url = route('customers.show', $customer);

        foreach ([$this->get($url), $this->get($url.'?modal=1', ['X-Requested-With' => 'XMLHttpRequest'])] as $response) {
            $doc = new \DOMDocument();
            $doc->loadHTML($response->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($doc);
            $options = '//select[@name="owner_id"]/option';
            $this->assertSame(['', (string) $eligible->id], array_map(fn ($o) => $o->getAttribute('value'), iterator_to_array($xpath->query($options.'[not(@disabled)]'))));
            $this->assertSame((string) $legacy->id, $xpath->query($options.'[@disabled and @selected]')->item(0)->getAttribute('value'));
        }

        $this->patch($url, ['sales_memo' => 'メモのみ更新'])->assertSessionHasNoErrors();
        $this->assertEquals($legacy->id, $customer->fresh()->owner_id);
        foreach ([$legacy, $inactive] as $invalid) {
            $this->patchJson($url, ['owner_id' => $invalid->id])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        }
        $this->patch($url, ['owner_id' => $eligible->id])->assertSessionHasNoErrors();
        $this->assertEquals($eligible->id, $customer->fresh()->owner_id);
        $this->patch($url, ['owner_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->owner_id);
    }

    public function test_invalid_customer_update_does_not_show_success_status(): void
    {
        $customer = Customer::create($this->customerData(['website_url' => 'https://example.com']));

        $response = $this->from('/opnavi/admin/customers/'.$customer->id)->patch('/opnavi/admin/customers/'.$customer->id, [
            'website_url' => 'invalid-url',
        ]);

        $response->assertRedirect('/opnavi/admin/customers/'.$customer->id);
        $response->assertSessionHasErrors('website_url');
        $response->assertSessionMissing('status');
        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $customer->id,
            'website_url' => 'https://example.com',
        ]);
    }

    public function test_detail_validation_returns_japanese_field_messages_and_keeps_the_draft_on_redirect(): void
    {
        $customer = Customer::create($this->customerData(['sales_memo' => '元のメモ']));
        $route = route('customers.show', $customer);
        $draft = ['website_url' => 'ftp://example.com', 'sales_memo' => '未保存のメモ', '_basic_customer' => (string) $customer->id];
        $message = 'Web URLは http:// または https:// で始まる正しいURLを入力してください。';
        $this->patchJson($route, $draft + ['owner_id' => -1])->assertUnprocessable()
            ->assertJsonPath('errors.website_url.0', $message)
            ->assertJsonPath('errors.owner_id.0', 'コール担当の選択内容を確認してください。');
        $this->from($route)->patch($route, $draft)->assertRedirect($route)->assertSessionHasErrors('website_url');
        $this->get($route)->assertOk()->assertSee($message)->assertSee('未保存のメモ')->assertSee('value="ftp://example.com"', false);
        $this->assertSame('元のメモ', $customer->fresh()->sales_memo);
    }

    public function test_memo_can_be_saved_with_a_missing_or_previously_imported_invalid_website(): void
    {
        foreach ([null, '未確認', 'じゃらん'] as $legacy) {
            $customer = Customer::create($this->customerData(['website_url' => $legacy]));
            $route = route('customers.show', $customer);
            $this->get($route)->assertSee('name="website_url" value=""', false)->assertDontSee('Webサイトを開く');
            $this->patch($route, ['website_url' => $legacy, 'sales_memo' => '保存確認'])->assertSessionHasNoErrors()->assertRedirect($route);
            $this->assertSame('保存確認', $customer->fresh()->sales_memo);
            $this->assertNull($customer->fresh()->website_url);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('detailModes')]
    public function test_saving_preserves_the_filtered_neighbor_even_when_the_memo_no_longer_matches(bool $drawer): void
    {
        $user = $this->appointmentUser();
        $this->actingAs($user);
        $data = ['sales_memo' => '対象', 'owner_id' => $user->id];
        $first = Customer::create($this->customerData(['ota_count' => 1] + $data));
        $other = Customer::create($this->customerData(['ota_count' => 2, 'owner_id' => null] + $data));
        $next = Customer::create($this->customerData(['ota_count' => 3] + $data));
        $query = ['keyword' => '対象', 'sort_by' => 'ota_count', 'sort_order' => 'asc'];
        $headers = $drawer ? ['X-Requested-With' => 'XMLHttpRequest'] : [];
        $route = route('user.customers.show', $first);
        $response = $this->get($route.'?'.http_build_query($query + ($drawer ? ['modal' => 1] : [])), $headers);
        $response->assertOk()->assertSee('name="nav_next" value="'.$next->id.'"', false);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $inputs = (new \DOMXPath($dom))->query('//form[@class="detail-form"]//input[@type="hidden"]');
        $params = [];
        foreach ($inputs as $input) {
            $params[] = urlencode($input->getAttribute('name')).'='.urlencode($input->getAttribute('value'));
        }
        parse_str(implode('&', $params), $data);
        $saved = $this->patch($route, $data + ['sales_memo' => '更新しました'], $headers);
        $saved->assertSessionHasNoErrors();
        $redirect = $saved->headers->get('Location');
        $after = $this->get($redirect, $headers)->assertOk();
        $after->assertViewHas('nextCustomer', fn ($neighbor) => $neighbor?->id === $next->id);
        $after->assertSee(route('user.customers.show', ['customer' => $next] + $query));
        $this->get($route.'?nav_next='.$other->id, $headers)->assertViewHas('nextCustomer', fn ($neighbor) => $neighbor === null);
    }

    public static function detailModes(): array
    {
        return ['別タブ' => [false], '一覧の詳細' => [true]];
    }

    public function test_customer_list_marks_status_for_cross_tab_sync(): void
    {
        $customer = Customer::create($this->customerData(['status' => '商談中']));

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSee('data-customer-row="'.$customer->id.'"', false);
        $response->assertSee('data-customer-name-link', false);
        $response->assertSee('data-customer-region', false);
        $response->assertSee('data-customer-area', false);
        $response->assertSee('data-customer-status-pill', false);
        $response->assertSee('data-customer-next-action-content', false);
        $response->assertSee('status-pill--negotiation', false);
    }

    public function test_customer_list_uses_status_class_for_added_status(): void
    {
        Customer::create($this->customerData(['status' => '見込み（アポイント後）']));

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSee('見込み（アポイント後）');
        $response->assertSee('status-pill--prospect-after-appointment', false);
    }

    public function test_customer_detail_marks_current_status_for_cross_tab_sync(): void
    {
        $customer = Customer::create($this->customerData([
            'status' => '契約',
            'next_action_at' => '2026-07-23 14:30:00',
        ]));

        $response = $this->get('/opnavi/admin/customers/'.$customer->id);

        $response->assertOk();
        $response->assertSee('data-current-customer-list-state', false);
        $response->assertSee('data-next-action-at="2026/07/23 14:30"', false);
        $response->assertSee('data-current-customer-status', false);
        $response->assertSee('data-customer-id="'.$customer->id.'"', false);
        $response->assertSee('status-pill--contracted', false);
    }

    public function test_customer_detail_hides_registered_at_field(): void
    {
        $customer = Customer::create($this->customerData());

        $response = $this->get('/opnavi/admin/customers/'.$customer->id);

        $response->assertOk();
        $response->assertSee('次回アクション日');
        $response->assertSee('name="next_action_at"', false);
        $response->assertSee('data-date-time-picker', false);
        $response->assertSee('aria-label="次回アクション日時を選択"', false);
        $response->assertDontSee('name="registered_at"', false);
        $response->assertDontSee('detail-registered-calendar-', false);
        $response->assertDontSee('aria-label="登録日を選択"', false);
    }

    public function test_detail_navigation_follows_current_list_sort_order(): void
    {
        $first = Customer::create($this->customerData([
            'business_name' => '先頭顧客',
            'next_action_at' => '2026-07-20',
        ]));
        $second = Customer::create($this->customerData([
            'business_name' => '次の顧客',
            'next_action_at' => '2026-07-21',
            'address' => '埼玉県さいたま市2-2-2',
        ]));
        $outOfOrderById = Customer::create($this->customerData([
            'business_name' => 'ID順では次だが一覧順ではない顧客',
            'next_action_at' => '2026-07-22',
            'address' => '埼玉県さいたま市3-3-3',
        ]));

        $response = $this->get('/opnavi/admin/customers/'.$first->id.'?sort_by=next_action_at&sort_order=asc');

        $response->assertOk();
        $response->assertSee(route('customers.show', [
            'customer' => $second,
            'sort_by' => 'next_action_at',
            'sort_order' => 'asc',
        ]));
        $response->assertDontSee(route('customers.show', [
            'customer' => $outOfOrderById,
            'sort_by' => 'next_action_at',
            'sort_order' => 'asc',
        ]));
    }

    public function test_next_action_sort_is_default_and_puts_empty_dates_last(): void
    {
        Customer::create($this->customerData([
            'business_name' => '未設定顧客',
            'next_action_at' => null,
        ]));
        Customer::create($this->customerData([
            'business_name' => '明日対応顧客',
            'next_action_at' => '2026-07-21',
            'address' => '埼玉県さいたま市2-2-2',
        ]));
        Customer::create($this->customerData([
            'business_name' => '今日対応顧客',
            'next_action_at' => '2026-07-20',
            'address' => '埼玉県さいたま市3-3-3',
        ]));

        $response = $this->get('/opnavi/admin/customers');

        $response->assertOk();
        $response->assertSeeInOrder(['今日対応顧客', '明日対応顧客', '未設定顧客']);
        $response->assertSee('次回アクション');
        $response->assertSee('2026/07/20');
        $response->assertSee('2026/07/21');
        $response->assertDontSee('>登録日</option>', false);
    }

    public function test_registered_at_sort_parameter_falls_back_to_next_action_sort(): void
    {
        Customer::create($this->customerData([
            'business_name' => '未設定顧客',
            'registered_at' => '2026-07-22',
            'next_action_at' => null,
        ]));
        Customer::create($this->customerData([
            'business_name' => '近い顧客',
            'registered_at' => '2026-07-20',
            'next_action_at' => '2026-07-20',
            'address' => '埼玉県さいたま市2-2-2',
        ]));

        $response = $this->get('/opnavi/admin/customers?sort_by=registered_at&sort_order=desc');

        $response->assertOk();
        $response->assertSeeInOrder(['近い顧客', '未設定顧客']);
        $response->assertDontSee('value="registered_at"', false);
    }

    public function test_selected_customers_owner_can_be_bulk_updated(): void
    {
        $owner = User::factory()->create(['name' => '荒', 'role' => 'appointment', 'is_active' => true]);
        $selectedCustomer = Customer::create($this->customerData(['business_name' => '選択顧客']));
        $otherCustomer = Customer::create($this->customerData(['business_name' => '未選択顧客', 'address' => '埼玉県川口市1-2-3']));
        $redirectTo = url('/opnavi/admin/customers?per_page=25');

        $response = $this->patch('/opnavi/admin/customers/bulk-owner', [
            'customer_ids' => [$selectedCustomer->id],
            'owner_id' => $owner->id,
            'redirect_to' => $redirectTo,
        ]);

        $response->assertRedirect($redirectTo);
        $response->assertSessionHas('status', '1件のコール担当を荒に更新しました');
        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $selectedCustomer->id,
            'owner_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('opnavi_customers', [
            'id' => $otherCustomer->id,
            'owner_id' => null,
        ]);
    }

    public function test_bulk_owner_choices_and_updates_only_allow_active_appointers_or_unassigned(): void
    {
        $owner = User::factory()->create(['role' => 'appointment', 'is_active' => true]);
        $customer = Customer::create($this->customerData(['owner_id' => $owner->id]));
        $ineligible = [];
        foreach ([['admin', true], ['sales', true], ['member', true], ['appointment', false]] as [$role, $active]) {
            $ineligible[] = User::factory()->create(['role' => $role, 'is_active' => $active]);
        }

        $html = $this->get('/opnavi/admin/customers')->assertOk()->getContent();
        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $options = (new \DOMXPath($doc))->query('//form[@id="bulk-owner-form"]//select[@name="owner_id"]/option');
        $this->assertSame(['', (string) $owner->id], array_map(fn ($option) => $option->getAttribute('value'), iterator_to_array($options)));

        foreach ($ineligible as $user) {
            $this->patch(route('customers.bulk-owner'), ['customer_ids' => [$customer->id], 'owner_id' => $user->id])
                ->assertSessionHasErrors('owner_id');
            $this->assertEquals($owner->id, $customer->fresh()->owner_id);
        }
        $this->patch(route('customers.bulk-owner'), ['customer_ids' => [$customer->id], 'owner_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->owner_id);
    }

    public function test_bulk_owner_update_requires_selected_customers(): void
    {
        $owner = User::factory()->create(['name' => '荒', 'is_active' => true]);

        $response = $this->from('/opnavi/admin/customers')->patch('/opnavi/admin/customers/bulk-owner', [
            'owner_id' => $owner->id,
        ]);

        $response->assertRedirect('/opnavi/admin/customers');
        $response->assertSessionHasErrors('customer_ids');
    }

    public function test_deleted_customer_detail_redirects_to_list_with_error(): void
    {
        $customer = Customer::create($this->customerData());
        $customer->delete();

        $response = $this->get('/opnavi/admin/customers/'.$customer->id);

        $response->assertRedirect('/opnavi/admin/customers');
        $response->assertSessionHas('error', '対象の顧客が見つかりません。別タブで削除された可能性があります。一覧を再読み込みしてください。');
    }

    public function test_deleted_customer_update_redirects_to_list_with_error(): void
    {
        $customer = Customer::create($this->customerData());
        $customer->delete();

        $response = $this->patch('/opnavi/admin/customers/'.$customer->id, [
            'sales_memo' => '別タブで編集中のメモ',
        ]);

        $response->assertRedirect('/opnavi/admin/customers');
        $response->assertSessionHas('error', '対象の顧客が見つかりません。別タブで削除された可能性があります。一覧を再読み込みしてください。');
    }

    public function test_deleted_customer_drawer_request_returns_not_found_message(): void
    {
        $customer = Customer::create($this->customerData());
        $customer->delete();

        $response = $this->get('/opnavi/admin/customers/'.$customer->id.'?modal=1', [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertNotFound();
        $response->assertSee('対象の顧客が見つかりません。別タブで削除された可能性があります。一覧を再読み込みしてください。');
    }

    public function test_user_customer_list_hides_admin_only_actions(): void
    {
        $user = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $user->id]));

        $response = $this->get('/opnavi/user/customers');

        $response->assertOk();
        $response->assertSee('顧客一覧');
        $response->assertDontSee('CSVインポート');
        $response->assertDontSee('一括コール担当設定');
        $response->assertDontSee('営業ダッシュボード');
        $response->assertSee(route('user.customers.show', $customer), false);
    }

    public function test_sales_user_customer_list_shows_only_sales_owned_customers(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $this->actingAs($user);

        Customer::create($this->customerData([
            'business_name' => '自分の営業担当顧客',
            'owner_id' => $otherUser->id,
            'sales_owner_id' => $user->id,
        ]));
        Customer::create($this->customerData([
            'business_name' => 'コール担当だけ自分の顧客',
            'owner_id' => $user->id,
            'sales_owner_id' => $otherUser->id,
            'address' => '埼玉県さいたま市4-4-4',
        ]));
        Customer::create($this->customerData([
            'business_name' => '他人の担当顧客',
            'owner_id' => $otherUser->id,
            'sales_owner_id' => $otherUser->id,
            'address' => '埼玉県さいたま市別住所1-2-3',
        ]));
        Customer::create($this->customerData([
            'business_name' => '未担当顧客',
            'owner_id' => null,
            'sales_owner_id' => null,
            'address' => '埼玉県さいたま市未担当1-2-3',
        ]));

        $response = $this->get('/opnavi/user/customers');

        $response->assertOk();
        $response->assertSee('自分の営業担当顧客');
        $response->assertDontSee('コール担当だけ自分の顧客');
        $response->assertDontSee('他人の担当顧客');
        $response->assertDontSee('未担当顧客');
    }

    public function test_appointment_user_customer_list_shows_only_call_owned_customers(): void
    {
        $user = $this->appointmentUser();
        $otherUser = $this->appointmentUser();
        $salesOwner = $this->salesUser();
        $this->actingAs($user);

        Customer::create($this->customerData([
            'business_name' => '自分のコール担当顧客',
            'owner_id' => $user->id,
            'sales_owner_id' => $salesOwner->id,
        ]));
        Customer::create($this->customerData([
            'business_name' => '営業担当だけ自分ではない顧客',
            'owner_id' => $otherUser->id,
            'sales_owner_id' => $salesOwner->id,
            'address' => '埼玉県さいたま市別住所1-2-3',
        ]));

        $response = $this->get('/opnavi/user/customers');

        $response->assertOk();
        $response->assertSee('自分のコール担当顧客');
        $response->assertDontSee('営業担当だけ自分ではない顧客');
    }

    public function test_user_customer_brand_is_not_clickable(): void
    {
        $this->actingAs($this->salesUser());

        $listResponse = $this->get('/opnavi/user/customers');

        $listResponse->assertOk();
        $listResponse->assertSee('<span class="brand">コキャッチ</span>', false);
        $listResponse->assertDontSee('href="'.route('user.home').'"', false);
    }

    public function test_user_customer_detail_hides_basic_edit_and_delete_actions(): void
    {
        $user = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $user->id]));

        $response = $this->get('/opnavi/user/customers/'.$customer->id);

        $response->assertOk();
        $response->assertSee('基本情報');
        $response->assertSee('履歴を登録');
        $response->assertSee('保存');
        $response->assertSee('action="'.route('user.customers.update', $customer).'"', false);
        $response->assertDontSee('顧客を削除');
        $response->assertDontSee('>削除<', false);
        $response->assertDontSee('action="'.route('customers.update', $customer).'"', false);
    }

    public function test_user_customer_activity_name_is_fixed_to_logged_in_user(): void
    {
        $user = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $user->id]));

        $response = $this->get('/opnavi/user/customers/'.$customer->id);

        $response->assertOk();
        $response->assertSee('<input type="hidden" name="user_id" value="'.$user->id.'">', false);
        $response->assertSee('Rank');
        $response->assertSee('<select name="rank" required>', false);
        $response->assertSee('<option value="A">A</option>', false);
        $response->assertSee('<option value="H">H</option>', false);
        $response->assertDontSee('<select name="user_id" required>', false);
    }

    public function test_user_customer_detail_updates_only_allowed_fields(): void
    {
        $owner = $this->salesUser();
        $this->actingAs($owner);
        $this->travelTo('2026-07-30 10:00:00');
        $customer = Customer::create($this->customerData([
            'business_name' => '変更前事業者',
            'owner_id' => null,
            'sales_owner_id' => $owner->id,
            'contact_phone' => '09011112222',
            'next_action_at' => null,
            'sales_memo' => '変更前メモ',
        ]));

        $response = $this->patch('/opnavi/user/customers/'.$customer->id, [
            'business_name' => '変更されてはいけない',
            'owner_id' => null,
            'contact_phone' => '09099998888',
            'next_action_at' => '2026-07-31T13:45',
            'sales_memo' => 'ユーザー画面で更新',
        ]);

        $response->assertRedirect('/opnavi/user/customers/'.$customer->id);
        $response->assertSessionHas('status', '保存しました');

        $customer->refresh();

        $this->assertSame('変更前事業者', $customer->business_name);
        $this->assertNull($customer->owner_id);
        $this->assertEquals($owner->id, $customer->sales_owner_id);
        $this->assertSame('09099998888', $customer->contact_phone);
        $this->assertSame('2026-07-31 13:45', $customer->next_action_at->format('Y-m-d H:i'));
        $this->assertSame('ユーザー画面で更新', $customer->sales_memo);
    }

    public function test_user_customer_detail_rejects_unowned_customer(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $otherUser->id]));

        $response = $this->get('/opnavi/user/customers/'.$customer->id);

        $response->assertRedirect('/opnavi/user/customers');
        $response->assertSessionHas('error', '担当外の顧客にはアクセスできません。');
    }

    public function test_user_customer_update_rejects_unowned_customer(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData([
            'sales_owner_id' => $otherUser->id,
            'sales_memo' => '変更前メモ',
        ]));

        $response = $this->patch('/opnavi/user/customers/'.$customer->id, [
            'sales_memo' => '変更されてはいけない',
        ]);

        $response->assertRedirect('/opnavi/user/customers');
        $response->assertSessionHas('error', '担当外の顧客にはアクセスできません。');

        $customer->refresh();
        $this->assertSame('変更前メモ', $customer->sales_memo);
    }

    public function test_user_customer_activity_registration_rejects_unowned_customer(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $otherUser->id]));

        $response = $this->post('/opnavi/user/customers/'.$customer->id.'/activities', [
            'action_at' => '2026-07-20 10:30:00',
            'user_id' => $user->id,
            'rank' => 'A',
            'status' => 'コール',
            'memo' => '登録されてはいけない履歴',
        ]);

        $response->assertRedirect('/opnavi/user/customers');
        $response->assertSessionHas('error', '担当外の顧客にはアクセスできません。');
        $this->assertDatabaseMissing('opnavi_activities', [
            'customer_id' => $customer->id,
            'memo' => '登録されてはいけない履歴',
        ]);
    }

    public function test_user_customer_activity_registration_uses_logged_in_user(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $salesOwner = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $user->id]));

        $response = $this->post('/opnavi/user/customers/'.$customer->id.'/activities', [
            'action_at' => '2026-07-20 10:30:00',
            'user_id' => $otherUser->id,
            'rank' => 'C',
            'contact_person' => '山田',
            'contact_status' => '担当（男）',
            'status' => 'APO',
            'sales_owner_id' => $salesOwner->id,
            'memo' => 'ログインユーザーで登録',
        ]);

        $response->assertRedirect('/opnavi/user/customers/'.$customer->id);
        $this->assertDatabaseHas('opnavi_activities', [
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'rank' => 'C',
            'memo' => 'ログインユーザーで登録',
        ]);
        $this->assertSame($salesOwner->id, (int) $customer->refresh()->sales_owner_id);
        $this->assertDatabaseMissing('opnavi_activities', [
            'customer_id' => $customer->id,
            'user_id' => $otherUser->id,
            'memo' => 'ログインユーザーで登録',
        ]);
    }

    public function test_user_customer_activity_update_uses_logged_in_user(): void
    {
        $user = $this->salesUser();
        $otherUser = $this->salesUser();
        $this->actingAs($user);
        $customer = Customer::create($this->customerData(['sales_owner_id' => $user->id]));
        $activity = Activity::create([
            'customer_id' => $customer->id,
            'action_at' => '2026-07-20 10:30:00',
            'user_id' => $otherUser->id,
            'rank' => 'A',
            'contact_person' => '山田',
            'contact_status' => '担当（男）',
            'status' => 'コール',
            'memo' => '更新前メモ',
        ]);

        $response = $this->patch('/opnavi/user/customers/'.$customer->id.'/activities/'.$activity->id, [
            'action_at' => '2026-07-21 11:00:00',
            'user_id' => $otherUser->id,
            'rank' => 'D',
            'contact_person' => '佐藤',
            'contact_status' => '社長',
            'status' => '初訪',
            'memo' => 'ログインユーザーで更新',
        ]);

        $response->assertRedirect('/opnavi/user/customers/'.$customer->id);
        $this->assertDatabaseHas('opnavi_activities', [
            'id' => $activity->id,
            'user_id' => $user->id,
            'rank' => 'D',
            'memo' => 'ログインユーザーで更新',
        ]);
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

    private function appointmentUser(): User
    {
        return User::factory()->create([
            'role' => 'appointment',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }
}
