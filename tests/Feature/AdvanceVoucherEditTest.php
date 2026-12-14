<?php

namespace Tests\Feature;

use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdvanceVoucherEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutMiddleware();
        foreach ([
            'companies' => 'id integer primary key, slug text',
            'customers' => 'id integer primary key, company_id integer, category_person_id integer, name text, city text, mobile_no text, is_active integer',
            'category_people' => 'id integer primary key, company_id integer, category_name text, is_system_default integer, created_at text, updated_at text',
            'items' => 'id integer primary key',
            'item_sets' => 'id integer primary key',
            'users' => 'id integer primary key',
            'sales' => 'id integer primary key, company_id integer, customer_id integer, net_total real, received_amount real, paid_amount real, use_silver_balance integer',
        ] as $table => $columns) {
            DB::statement("CREATE TABLE $table ($columns)");
        }
        (require database_path('migrations/2026_05_30_120000_create_customer_advance_ledgers_table.php'))->up();
        (require database_path('migrations/2026_08_14_000001_create_customer_advance_vouchers_tables.php'))->up();
        DB::table('companies')->insert([['id' => 1, 'slug' => 'main'], ['id' => 2, 'slug' => 'branch']]);
        DB::table('customers')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Test Party', 'is_active' => 1]);
    }

    public function test_cash_edit_opens_saved_form_and_replaces_original_amount(): void
    {
        $ledger = CustomerAdvanceLedger::create(['company_id' => 1, 'customer_id' => 1, 'entry_date' => '2026-11-28',
            'entry_type' => 'receive_amount', 'cash_in' => 5000]);
        $voucher = CustomerAdvanceVoucher::create(['company_id' => 1, 'customer_id' => 1, 'ledger_id' => $ledger->id,
            'entry_type' => 'receive_amount', 'voucher_no' => 'RP-001', 'voucher_date' => '2026-11-28', 'amount' => 5000, 'cash_in' => 5000]);
        $admin = \Mockery::mock(\App\Models\User::class)->makePartial();
        $admin->shouldReceive('hasRole')->with('company_admin')->andReturnTrue();
        $this->actingAs($admin);
        $list = $this->get(route('company.sales.advance.index', 'main'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('data.0.voucher_no', 'RP-001');
        $html = new \DOMDocument();
        $html->loadHTML($list->json('data.0.actions'));
        $editUrl = $html->getElementsByTagName('a')->item(0)->getAttribute('href');
        $key = basename(dirname(parse_url($editUrl, PHP_URL_PATH)));
        $this->assertSame((string) $voucher->id, Crypt::decryptString($key));
        $path = route('company.sales.advance.update', ['main', $key]);
        app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/order_views'));
        app('view')->share('errors', new \Illuminate\Support\ViewErrorBag());
        $this->get($editUrl)->assertOk()->assertSee('Update Voucher')
            ->assertSee('action="'.$path.'"', false)->assertSee('RP-001')->assertSee('Test Party');
        $this->get(route('company.sales.advance.edit', ['branch', $key]))->assertNotFound();
        $this->put(route('company.sales.advance.update', ['branch', $key]))->assertNotFound();
        foreach ([(string) $voucher->id, 'invalid-key'] as $invalidKey) {
            $this->get(route('company.sales.advance.edit', ['main', $invalidKey]))->assertNotFound();
            $this->put(route('company.sales.advance.update', ['main', $invalidKey]))->assertNotFound();
        }
        $body = ['customer_id' => 1, 'entry_date' => '2026-12-01', 'entry_type' => 'receive_amount',
            'payment_mode' => 'online', 'amount' => 4500, 'advance_items_payload' => '[]'];
        $this->put($path, $body)->assertRedirect(route('company.sales.advance.index', 'main'));
        $this->put($path, $body)->assertRedirect();
        $this->assertEquals(4500, CustomerAdvanceLedger::sum('cash_in'));
        $this->assertDatabaseHas('customer_advance_vouchers', ['id' => $voucher->id, 'voucher_no' => 'RP-001', 'ledger_id' => $ledger->id, 'amount' => 4500]);
        $this->assertDatabaseCount('customer_advance_vouchers', 1);
    }

    public function test_conversion_edit_uses_original_grams_and_rejects_an_overdraw(): void
    {
        $base = ['company_id' => 1, 'customer_id' => 1, 'entry_date' => '2026-11-28', 'metal_type' => 'silver'];
        CustomerAdvanceLedger::create($base + ['entry_type' => 'receive_metal', 'metal_in' => 12]);
        $conversion = ['entry_type' => 'convert_to_rupees', 'metal_out' => 10.976, 'cash_in' => 1800.06, 'rate' => 164];
        $ledger = CustomerAdvanceLedger::create($base + $conversion);
        $voucher = CustomerAdvanceVoucher::create($conversion + ['company_id' => 1, 'customer_id' => 1, 'ledger_id' => $ledger->id,
            'voucher_date' => '2026-11-28', 'voucher_no' => 'RP-003', 'metal_type' => 'silver', 'amount' => 10.98]);
        $path = route('company.sales.advance.update', ['main', Crypt::encryptString((string) $voucher->id)]);
        $body = ['customer_id' => 1, 'entry_date' => '2026-11-28', 'entry_type' => 'convert_to_rupees',
            'metal_type' => 'silver', 'rate' => 150, 'advance_items_payload' => '[]'];
        $this->put($path, $body + ['amount' => 10.976])->assertRedirect();
        $this->assertEquals(1646.40, $ledger->fresh()->cash_in);
        $this->putJson($path, $body + ['amount' => 13])->assertUnprocessable();
        $this->assertEquals(10.976, $voucher->fresh()->metal_out);
        $this->assertEquals(1646.40, CustomerAdvanceLedger::sum('cash_in'));
    }

    public function test_item_edit_preserves_line_identity_and_rolls_back_invalid_update(): void
    {
        $voucher = CustomerAdvanceVoucher::create(['company_id' => 1, 'customer_id' => 1,
            'entry_type' => 'item_receive', 'voucher_no' => 'RP-002', 'voucher_date' => '2026-11-28']);
        $line = $voucher->items()->create(['item_name' => 'Silver Fine', 'metal_type' => 'silver', 'fine_weight' => 100]);
        $ledger = CustomerAdvanceLedger::create(['company_id' => 1, 'customer_id' => 1, 'entry_date' => '2026-11-28',
            'entry_type' => 'item_receive', 'reference_type' => 'customer_advance_voucher', 'reference_id' => $voucher->id,
            'metal_type' => 'silver', 'metal_in' => 100]);
        $voucher->update(['ledger_id' => $ledger->id]);
        $path = route('company.sales.advance.update', ['main', Crypt::encryptString((string) $voucher->id)]);
        $body = ['customer_id' => 1, 'entry_date' => '2026-12-01', 'entry_type' => 'item_receive'];
        $this->putJson($path, $body + ['advance_items_payload' => '[]'])->assertUnprocessable();
        $this->assertEquals(100, $ledger->fresh()->metal_in);
        $this->put($path, $body + ['advance_items_payload' => json_encode([['voucher_item_id' => $line->id,
            'item_name' => 'Silver Fine', 'metal_type' => 'silver', 'fine_weight' => 90]])])->assertRedirect();
        $this->assertEquals(90, $line->fresh()->fine_weight);
        $this->assertEquals(90, $voucher->fresh()->ledger->metal_in);
        $this->assertDatabaseCount('customer_advance_ledgers', 1);
        $this->assertDatabaseCount('customer_advance_voucher_items', 1);
    }
}
