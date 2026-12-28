<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LicenseTagMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('licenses', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('service_id');
        });
    }

    public function test_migration_seeds_tags_and_only_assigns_recognized_legacy_licenses(): void
    {
        $niniService = DB::table('services')->insertGetId(['name' => 'Software de Facturación P.O.S']);
        $marketingService = DB::table('services')->insertGetId(['name' => 'ADS-Pauta-Estrategia']);
        $webService = DB::table('services')->insertGetId(['name' => 'Páginas Web']);
        $softwareService = DB::table('services')->insertGetId(['name' => 'Software Personalizado']);
        $otherService = DB::table('services')->insertGetId(['name' => 'Servicios generales']);

        $niniLicense = $this->createLicense($niniService, 'Nini P.O.S. - Demo');
        $marketingLicense = $this->createLicense($marketingService, 'Marketing Meta y ADS');
        $webDesignLicense = $this->createLicense($webService, 'Diseño y desarrollo Página Web');
        $softwareLicense = $this->createLicense($softwareService, 'Orders - Desarrollo de software');
        $unmatchedLicense = $this->createLicense($otherService, 'Licencia de soporte');

        $migration = require database_path('migrations/2026_12_28_000001_create_license_tags_table.php');
        $migration->up();

        $this->assertSame(
            ['diseno', 'marketing', 'nini', 'software'],
            DB::table('license_tags')->orderBy('slug')->pluck('slug')->all()
        );
        $this->assertSame(['Nini'], $this->tagNamesForLicense($niniLicense));
        $this->assertSame(['Marketing'], $this->tagNamesForLicense($marketingLicense));
        $this->assertSame(['Diseño', 'Software'], $this->tagNamesForLicense($webDesignLicense));
        $this->assertSame(['Software'], $this->tagNamesForLicense($softwareLicense));
        $this->assertSame([], $this->tagNamesForLicense($unmatchedLicense));
    }

    private function createLicense(int $serviceId, string $name): int
    {
        return DB::table('licenses')->insertGetId([
            'name' => $name,
            'service_id' => $serviceId,
        ]);
    }

    private function tagNamesForLicense(int $licenseId): array
    {
        return DB::table('license_tag_license')
            ->join('license_tags', 'license_tags.id', '=', 'license_tag_license.tag_id')
            ->where('license_tag_license.license_id', $licenseId)
            ->orderBy('license_tags.name')
            ->pluck('license_tags.name')
            ->all();
    }
}
