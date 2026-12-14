<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\CustomerAdvanceApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiItemReceiptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'companies'=>'id integer primary key, name text, slug text, voucher_prefix text, status integer default 1',
            'sales'=>'id integer primary key, company_id integer, customer_id integer, sale_date text, net_total real, received_amount real, paid_amount real, use_silver_balance integer',
            'users'=>'id integer primary key',
            'category_people'=>'id integer primary key autoincrement, company_id integer, category_name text, is_system_default integer, created_at text, updated_at text',
            'customers'=>'id integer primary key, company_id integer, category_person_id integer, name text, is_active integer',
            'items'=>'id integer primary key, company_id integer, item_name text, metal text',
            'item_sets'=>'id integer primary key',
            'company_voucher_counters'=>'company_id integer, module text, last_number integer',
        ] as $table=>$columns) DB::statement("CREATE TABLE $table ($columns)");
        (require database_path('migrations/2026_05_30_120000_create_customer_advance_ledgers_table.php'))->up();
        (require database_path('migrations/2026_08_14_000001_create_customer_advance_vouchers_tables.php'))->up();
        DB::table('companies')->insert(['id'=>1,'name'=>'Test','slug'=>'test']);
        DB::table('users')->insert(['id'=>1]);
        DB::table('category_people')->insert(['id'=>1,'company_id'=>1,'category_name'=>'Customer']);
        DB::table('customers')->insert(['id'=>180,'company_id'=>1,'category_person_id'=>1,'name'=>'Customer','is_active'=>1]);
        DB::table('items')->insert(['id'=>331,'company_id'=>1,'item_name'=>'Patru','metal'=>'Silver']);
    }

    private function send(array $body)
    {
        $r = Request::create('/api/sales/advance-ledger/entries','POST',$body);
        $user = new \App\Models\User;
        $user->forceFill(['id'=>1,'company_id'=>1]);
        $user->setRelation('company', \App\Models\Company::findOrFail(1));
        $r->setUserResolver(fn() => $user);
        return app(CustomerAdvanceApiController::class)->store($r);
    }

    private function payload(): array
    {
        return ['entry_date'=>'2026-10-12','customer_id'=>180,'remarks'=>'','items'=>[
            ['product_id'=>331,'gross_weight'=>58.86,'other_weight'=>0,'net_weight'=>58.86,
            'purity'=>93.5,'waste_percent'=>0,'net_purity'=>93.5,'fine_weight'=>55.034,'metal_rate'=>0,'labour_rate'=>50]
        ]];
    }

    private function signInForEdit(bool $canEdit = true): void
    {
        $this->withoutMiddleware();
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->forceFill(['id' => 1, 'company_id' => 1]);
        $user->setRelation('company', \App\Models\Company::findOrFail(1));
        $user->shouldReceive('hasRole')->with('company_admin')->andReturn(false);
        $user->shouldReceive('hasAnyPermission')->andReturn($canEdit);
        $this->actingAs($user);
    }

    public function test_edit_url_updates_item_weight_once_and_keeps_line_on_header_edit(): void
    {
        $voucher = $this->send($this->payload())->getData(true)['voucher'];
        $this->signInForEdit();
        $this->getJson($voucher['edit_url'])->assertOk()->assertJsonPath('data.voucher_no', $voucher['voucher_no']);
        $rowId = $voucher['items'][0]['id'];
        $body = ['items' => [['id' => $rowId, 'gross_weight' => 100]]];
        foreach ([$body, $body, ['remarks' => 'Checked weight']] as $input) {
            $this->putJson($voucher['edit_url'], $input)->assertOk()
                ->assertJsonPath('data.items.0.id', $rowId)->assertJsonPath('balance.metal_balance.silver', 93.5);
        }
        $this->putJson($voucher['edit_url'], ['items' => [['id' => $rowId, 'other_weight' => 110]]])->assertUnprocessable();
        $this->putJson($voucher['edit_url'], ['items' => [['id' => $rowId + 1]]])->assertUnprocessable();
        $this->assertDatabaseCount('customer_advance_ledgers', 1);
        $this->assertDatabaseHas('customer_advance_voucher_items', ['id' => $rowId, 'gross_weight' => 100, 'labour_amount' => 5000]);
    }

    public function test_history_pdf_defaults_to_today_and_generated_links_honor_the_cutoff(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 12:00:00'));
        $first = $this->send(['customer_id' => 180, 'entry_date' => '2026-12-01', 'amount' => 500])->getData(true)['voucher'];
        $this->send(['customer_id' => 180, 'entry_date' => '2026-12-02', 'amount' => 100]);
        $this->signInForEdit();
        $reports = [];
        view()->composer('company.sales.pdf.advance_ledger_history', function ($view) use (&$reports) {
            $reports[] = $view->getData();
        });
        $url = '/api/sales/advance-ledger/pdf-url?customer_id=180';
        $inline = $this->get($url.'&direct=1&mode=inline')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $inline->getContent());
        $this->assertSame('2026-12-02', $reports[0]['tillDate']->toDateString());
        $this->assertEquals(600, $reports[0]['balance']['cash_balance']);
        $links = $this->getJson($url.'&till_date=2026-12-01&mode=download')->assertOk()->json('data');
        $this->assertStringContainsString('till_date=2026-12-01', $links['url']);
        $this->get($links['api_pdf_url'])->assertOk()->assertDownload('advance-ledger-history-180.pdf');
        $this->assertSame('2026-12-01', $reports[1]['tillDate']->toDateString());
        $this->assertSame([$first['voucher_no']], $reports[1]['rows']->pluck('voucher_no')->all());
        $this->assertEquals(500, $reports[1]['balance']['cash_balance']);
        $this->getJson($url.'&direct=1&till_date=invalid')->assertUnprocessable();
    }

    public function test_edit_cash_by_voucher_id_respects_permission_and_company(): void
    {
        $voucher = $this->send(['entry_date' => '2026-11-28', 'customer_id' => 180, 'amount' => 5000])->getData(true)['voucher'];
        $url = '/api/sales/advance-ledger/vouchers/'.$voucher['id'];
        $this->signInForEdit(false);
        $this->putJson($url, ['amount' => 4500])->assertForbidden();
        $this->signInForEdit();
        $this->putJson($url, ['amount' => 4500])->assertOk()->assertJsonPath('balance.cash_balance', 4500)
            ->assertJsonPath('data.voucher_no', $voucher['voucher_no']);
        $otherCompanyId = DB::table('companies')->insertGetId(['name' => 'Another company']);
        DB::table('customer_advance_vouchers')->where('id', $voucher['id'])->update(['company_id' => $otherCompanyId]);
        $this->putJson($url, ['amount' => 500])->assertNotFound();
        $this->assertDatabaseCount('customer_advance_ledgers', 1);
    }

    public function test_browser_link_opens_inline_without_login_and_expires(): void
    {
        $this->signInForEdit();
        $link = $this->getJson('/api/sales/advance-ledger/pdf-url?customer_id=180')
            ->assertOk()->json('data.url');
        $this->app['auth']->forgetGuards();
        $this->withMiddleware();

        $pdf = $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline', $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->get(str_replace('customer_id=180', 'customer_id=181', $link))->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_conversion_edit_accepts_fine_weight_and_keeps_api_amount_in_rupees(): void
    {
        $base = ['customer_id' => 180, 'entry_date' => '2026-12-01', 'metal_type' => 'silver'];
        $this->send($base + ['entry_type' => 'receive_metal', 'fine_weight' => 20]);
        $voucher = $this->send($base + ['entry_type' => 'convert_to_rupees', 'fine_weight' => 10, 'rate' => 150])->getData(true)['voucher'];
        $this->signInForEdit();
        $this->putJson($voucher['edit_url'], ['fine_weight' => 12, 'rate' => 160])->assertOk()
            ->assertJsonPath('data.amount', 1920)->assertJsonPath('balance.metal_balance.silver', 8);
        $this->putJson($voucher['edit_url'], ['fine_weight' => 21])->assertUnprocessable();
        $this->assertDatabaseHas('customer_advance_vouchers', ['id' => $voucher['id'], 'cash_in' => 1920, 'metal_out' => 12]);
    }

    public function test_items_without_cash_create_stock_and_fine_credit(): void
    {
        $response = $this->send($this->payload());
        $this->assertEquals(200,$response->getStatusCode());
        $data = $response->getData(true);
        $this->assertEquals('item_receive',$data['voucher']['entry_type']);
        $this->assertEquals(58.86,$data['voucher']['items'][0]['net_weight']);
        $this->assertEquals(55.034,$data['balance']['metal_balance']['silver']);
        $this->assertEquals(2943,$data['voucher']['items'][0]['labour_amount']);
        $this->assertEquals(0,$data['balance']['cash_balance']);
        $this->assertEquals(1,DB::table('customer_advance_voucher_items')->count());
    }

    public function test_foreign_product_is_rejected_without_writes(): void
    {
        DB::table('items')->where('id',331)->update(['company_id'=>2]);
        $this->assertEquals(422,$this->send($this->payload())->getStatusCode());
        $this->assertEquals(0,DB::table('customer_advance_vouchers')->count());
    }

    public function test_invalid_weights_and_empty_items_are_rejected(): void
    {
        $body=$this->payload(); $body['items'][0]['other_weight']=60;
        $this->assertEquals(422,$this->send($body)->getStatusCode());
        $body['items']=[];
        $this->assertEquals(422,$this->send($body)->getStatusCode());
        $this->assertEquals(0,DB::table('customer_advance_vouchers')->count());
    }

    public function test_cash_only_request_still_requires_positive_amount(): void
    {
        $body=['entry_date'=>'2026-10-12','customer_id'=>180];
        $this->assertEquals(422,$this->send($body)->getStatusCode());
        $body['amount']=500;
        $response=$this->send($body);
        $this->assertEquals(200,$response->getStatusCode());
        $this->assertEquals(500,$response->getData(true)['balance']['cash_balance']);
        $this->assertEquals(0,DB::table('customer_advance_voucher_items')->count());
    }
}
