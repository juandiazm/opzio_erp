<?php

namespace Tests\Unit;

use App\Models\client;
use App\traits\nini_integration_trait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NiniClientIdentificationTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    public function test_it_normalizes_nits_and_formats_them_for_siigo_as_companies(): void
    {
        $integration = $this->integration();

        $this->assertSame('900123456', $integration->cleanNit('900.123.456-8'));
        $this->assertSame('900123456', $integration->cleanNit('900123456'));
        $this->assertSame('900123456', $integration->cleanNit('9001234568'));
        $this->assertSame('900123456-8', $integration->formatNitForSiigo('900.123.456-8'));
    }

    public function test_it_finds_existing_clients_with_or_without_the_verification_digit(): void
    {
        $clientId = DB::table('clients')->insertGetId([
            'identification' => '900.123.456-8',
            'identification_type' => 0,
            'description' => null,
        ]);
        $integration = $this->integration();

        $withoutVerificationDigit = $integration->findExistingClient('900123456', '900123456');
        $withVerificationDigit = $integration->findExistingClient('900123456', '9001234568');
        $withFormatting = $integration->findExistingClient('900123456', '900.123.456-8');

        $this->assertSame($clientId, $withoutVerificationDigit->id);
        $this->assertSame($clientId, $withVerificationDigit->id);
        $this->assertSame($clientId, $withFormatting->id);
    }

    public function test_it_matches_an_eight_digit_base_to_an_existing_nit_with_its_verification_digit(): void
    {
        $integration = $this->integration();
        $formattedNit = $integration->formatNitForSiigo('12345678');
        $clientId = DB::table('clients')->insertGetId([
            'identification' => $formattedNit,
            'identification_type' => 0,
            'description' => null,
        ]);

        $client = $integration->findExistingClient('12345678', '12345678');

        $this->assertSame('12345678-8', $formattedNit);
        $this->assertSame($clientId, $client->id);
    }

    public function test_it_prefers_the_existing_client_over_a_legacy_nini_duplicate(): void
    {
        $existingClientId = DB::table('clients')->insertGetId([
            'identification' => '12345678-8',
            'identification_type' => 0,
            'description' => 'Cliente existente',
        ]);
        DB::table('clients')->insert([
            'identification' => '12345678',
            'identification_type' => 1,
            'description' => 'Cliente creado automáticamente desde Nini P.O.S. - NIT: 12345678',
        ]);
        $integration = $this->integration();

        $client = $integration->findExistingClient('12345678', '12345678');

        $this->assertSame($existingClientId, $client->id);
    }

    public function test_it_finds_legacy_nini_clients_even_when_their_type_or_verification_digit_is_wrong(): void
    {
        $clientId = DB::table('clients')->insertGetId([
            'identification' => '900123456-7',
            'identification_type' => 1,
            'description' => 'Cliente creado automáticamente desde Nini P.O.S. - NIT: 900123456-7',
        ]);
        $integration = $this->integration();

        $client = $integration->findExistingClient('900123456', '900123456');

        $this->assertSame($clientId, $client->id);
    }

    public function test_it_does_not_match_an_unrelated_person_id_by_nit_prefix(): void
    {
        DB::table('clients')->insert([
            'identification' => '9001234567',
            'identification_type' => 1,
            'description' => 'Cliente persona natural',
        ]);
        $integration = $this->integration();

        $this->assertNull($integration->findExistingClient('900123456', '900123456'));
    }

    private function integration(): object
    {
        return new class {
            use nini_integration_trait {
                NiniIntegration_CleanNit as public cleanNit;
                NiniIntegration_FormatNitForSiigo as public formatNitForSiigo;
                NiniIntegration_FindExistingClient as public findExistingClient;
            }
        };
    }
}
