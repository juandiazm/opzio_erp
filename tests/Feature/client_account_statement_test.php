<?php

namespace Tests\Feature;

use App\Models\client;
use App\Services\ClientAccountStatementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class client_account_statement_test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id');
            $table->string('unique_id');
            $table->string('bill_name')->nullable();
            $table->string('client_identification')->nullable();
            $table->string('client_name')->nullable();
            $table->text('description')->nullable();
            $table->decimal('total', 20, 2);
            $table->string('bill_final_value')->nullable();
            $table->tinyInteger('state')->default(0);
            $table->tinyInteger('payment_state')->default(0);
            $table->date('payment_date')->nullable();
            $table->date('timely_payment')->nullable();
            $table->date('cutoff_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('income_advances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('income_id');
            $table->decimal('amount', 20, 2);
            $table->date('payment_date');
            $table->timestamps();
        });

        Schema::create('income_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('income_id');
            $table->tinyInteger('payment_state')->default(0);
            $table->decimal('total', 20, 2);
            $table->dateTime('payment_date')->nullable();
            $table->timestamps();
        });
    }

    public function test_statement_separates_approved_balances_and_counts_mora_from_timely_payment_date(): void
    {
        $overdueIncomeId = $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'overdue-001',
            'total' => 1000,
            'timely_payment' => '2026-03-01',
            'cutoff_date' => '2026-03-10',
        ]);
        $pendingIncomeId = $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'pending-001',
            'total' => 500,
            'timely_payment' => '2026-03-20',
            'cutoff_date' => '2026-03-31',
        ]);
        $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'paid-001',
            'total' => 800,
            'bill_final_value' => '800',
            'state' => 3,
            'payment_state' => 1,
        ]);
        $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'rejected-001',
            'total' => 300,
            'state' => 1,
        ]);
        $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'invoiced-001',
            'total' => 400,
            'state' => 4,
        ]);

        DB::table('income_advances')->insert([
            [
                'income_id' => $overdueIncomeId,
                'amount' => 100,
                'payment_date' => '2026-03-05',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'income_id' => $pendingIncomeId,
                'amount' => 50,
                'payment_date' => '2026-03-12',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('income_payments')->insert([
            [
                'income_id' => $overdueIncomeId,
                'payment_state' => 1,
                'total' => 150,
                'payment_date' => '2026-03-06 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'income_id' => $overdueIncomeId,
                'payment_state' => 2,
                'total' => 500,
                'payment_date' => '2026-03-07 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'income_id' => $pendingIncomeId,
                'payment_state' => 2,
                'total' => 300,
                'payment_date' => '2026-03-13 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $asOf = Carbon::parse('2026-03-15');
        $service = new ClientAccountStatementService();
        $summary = $service->summarizeForClients([1, 2], $asOf);
        $client = new client();
        $client->id = 1;
        $client->setRelation('country', null);
        $statement = $service->buildStatement($client, $asOf);

        $this->assertSame(1200.0, $summary[1]['pending_total']);
        $this->assertSame(750.0, $summary[1]['overdue_total']);
        $this->assertSame(0.0, $summary[2]['pending_total']);
        $this->assertSame(1200.0, $statement['pending_total']);
        $this->assertSame(750.0, $statement['overdue_total']);
        $this->assertSame(450.0, $statement['not_overdue_total']);
        $this->assertCount(1, $statement['overdue_incomes']);
        $this->assertCount(1, $statement['pending_incomes']);
        $this->assertSame('overdue-001', $statement['overdue_incomes'][0]['unique_id']);
        $this->assertSame(14, $statement['overdue_incomes'][0]['days_overdue']);

        $html = view('pdf.client_account_statement', [
            'Data' => [
                'client' => $client,
                'statement' => $statement,
                'public_path' => public_path().'/',
            ],
        ])->render();

        $overduePosition = strpos($html, '1. Facturas vencidas');
        $pendingPosition = strpos($html, '2. Facturas pendientes y no vencidas');
        $this->assertNotFalse($overduePosition);
        $this->assertNotFalse($pendingPosition);
        $this->assertLessThan($pendingPosition, $overduePosition);
        $this->assertStringContainsString('14 días', $html);
    }

    public function test_statement_requires_paid_state_and_uses_invoice_total_for_unpaid_incomes(): void
    {
        $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'approved-with-paid-value-001',
            'total' => 1200,
            'bill_final_value' => '250',
            'state' => 2,
            'payment_state' => 0,
        ]);
        $this->createIncome([
            'client_id' => 1,
            'unique_id' => 'approved-with-paid-flag-001',
            'total' => 600,
            'bill_final_value' => '400',
            'state' => 2,
            'payment_state' => 1,
            'payment_date' => '2026-03-10',
        ]);

        $client = new client();
        $client->id = 1;
        $client->setRelation('country', null);
        $statement = (new ClientAccountStatementService())->buildStatement(
            $client,
            Carbon::parse('2026-03-15')
        );
        $incomes = collect($statement['pending_incomes'])->keyBy('unique_id');

        $this->assertSame(2, $statement['invoice_count']);
        $this->assertSame(1800.0, $statement['pending_total']);
        $this->assertSame(1200.0, $incomes['approved-with-paid-value-001']['total_amount']);
        $this->assertSame(600.0, $incomes['approved-with-paid-flag-001']['total_amount']);
    }

    private function createIncome(array $overrides): int
    {
        $date = '2026-03-01 10:00:00';
        $income = array_merge([
            'client_id' => 1,
            'unique_id' => 'approved-001',
            'bill_name' => null,
            'client_identification' => '900123456',
            'client_name' => 'Cliente de prueba',
            'description' => 'Servicio de prueba',
            'total' => 1000,
            'bill_final_value' => null,
            'state' => 2,
            'payment_state' => 0,
            'payment_date' => null,
            'timely_payment' => '2026-03-01',
            'cutoff_date' => '2026-03-31',
            'created_at' => $date,
            'updated_at' => $date,
            'deleted_at' => null,
        ], $overrides);

        return (int) DB::table('incomes')->insertGetId($income);
    }
}
