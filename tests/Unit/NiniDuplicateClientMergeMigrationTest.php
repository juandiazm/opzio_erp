<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NiniDuplicateClientMergeMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('identification')->unique();
            $table->tinyInteger('identification_type');
            $table->text('description')->nullable();
        });
        Schema::create('incomes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
        });
        Schema::create('licenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
        });
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    public function test_it_transfers_income_and_license_rows_before_deleting_the_duplicate_client(): void
    {
        $originalId = DB::table('clients')->insertGetId([
            'identification' => '12345678-8',
            'identification_type' => 0,
            'description' => 'Cliente existente',
        ]);
        $duplicateId = DB::table('clients')->insertGetId([
            'identification' => '12345678',
            'identification_type' => 1,
            'description' => 'Cliente creado automáticamente desde Nini P.O.S. - NIT: 12345678',
        ]);
        $incomeId = DB::table('incomes')->insertGetId(['client_id' => $duplicateId]);
        $licenseId = DB::table('licenses')->insertGetId(['client_id' => $duplicateId]);

        $this->runMigration();

        $this->assertTrue(DB::table('clients')->where('id', $originalId)->exists());
        $this->assertFalse(DB::table('clients')->where('id', $duplicateId)->exists());
        $this->assertSame($originalId, (int) DB::table('incomes')->where('id', $incomeId)->value('client_id'));
        $this->assertSame($originalId, (int) DB::table('licenses')->where('id', $licenseId)->value('client_id'));
    }

    public function test_it_aborts_without_changes_when_more_than_one_original_client_matches(): void
    {
        DB::table('clients')->insert([
            ['identification' => '12345678-8', 'identification_type' => 0, 'description' => 'Cliente existente A'],
            ['identification' => '12.345.678-8', 'identification_type' => 0, 'description' => 'Cliente existente B'],
            [
                'identification' => '12345678',
                'identification_type' => 1,
                'description' => 'Cliente creado automáticamente desde Nini P.O.S. - NIT: 12345678',
            ],
        ]);
        $duplicateId = (int) DB::table('clients')->where('identification', '12345678')->value('id');
        $incomeId = DB::table('incomes')->insertGetId(['client_id' => $duplicateId]);
        $licenseId = DB::table('licenses')->insertGetId(['client_id' => $duplicateId]);

        try {
            $this->runMigration();
            $this->fail('The migration should reject an ambiguous client match.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Multiple existing clients match', $exception->getMessage());
        }

        $this->assertTrue(DB::table('clients')->where('id', $duplicateId)->exists());
        $this->assertSame($duplicateId, (int) DB::table('incomes')->where('id', $incomeId)->value('client_id'));
        $this->assertSame($duplicateId, (int) DB::table('licenses')->where('id', $licenseId)->value('client_id'));
    }

    public function test_it_aborts_without_changes_when_untransferred_client_references_exist(): void
    {
        $originalId = DB::table('clients')->insertGetId([
            'identification' => '12345678-8',
            'identification_type' => 0,
            'description' => 'Cliente existente',
        ]);
        $duplicateId = DB::table('clients')->insertGetId([
            'identification' => '12345678',
            'identification_type' => 1,
            'description' => 'Cliente creado automáticamente desde Nini P.O.S. - NIT: 12345678',
        ]);
        DB::table('incomes')->insert(['client_id' => $duplicateId]);
        DB::table('licenses')->insert(['client_id' => $duplicateId]);
        Schema::create('client_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
        });
        DB::table('client_documents')->insert(['client_id' => $duplicateId]);

        try {
            $this->runMigration();
            $this->fail('The migration should reject untransferred client references.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('untransferred references in client_documents', $exception->getMessage());
        }

        $this->assertTrue(DB::table('clients')->where('id', $duplicateId)->exists());
        $this->assertSame($duplicateId, (int) DB::table('incomes')->value('client_id'));
        $this->assertSame($duplicateId, (int) DB::table('licenses')->value('client_id'));
        $this->assertSame($originalId, (int) DB::table('clients')->where('identification', '12345678-8')->value('id'));
    }

    private function runMigration(): void
    {
        $migration = require base_path('database/migrations/2026_12_22_000001_merge_nini_duplicate_clients.php');
        $migration->up();
    }
}
