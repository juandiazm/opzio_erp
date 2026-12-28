<?php

namespace Tests\Feature;

use App\Http\Controllers\licenses_controller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LicenseTagManagementTest extends TestCase
{
    private int $clientId;
    private int $serviceId;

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
            $table->string('name');
            $table->string('lastname')->nullable();
        });
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('tax_id')->nullable();
        });
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('last_name')->nullable();
            $table->softDeletes();
        });
        Schema::create('licenses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('client_id');
            $table->string('name');
            $table->unsignedBigInteger('service_id');
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('value')->default(0);
            $table->boolean('active')->default(true);
            $table->unsignedTinyInteger('type')->default(1);
            $table->unsignedInteger('recurrence_months')->nullable();
            $table->string('unique_id')->nullable();
            $table->dateTime('last_billing_date')->nullable();
            $table->dateTime('next_billing_date')->nullable();
            $table->dateTime('last_payed_date')->nullable();
            $table->integer('remaining_days')->nullable();
            $table->integer('days_to_expire')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('license_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->timestamps();
        });
        Schema::create('license_tag_license', function (Blueprint $table): void {
            $table->unsignedBigInteger('license_id');
            $table->unsignedBigInteger('tag_id');
            $table->timestamps();
            $table->primary(['license_id', 'tag_id']);
        });

        $this->clientId = DB::table('clients')->insertGetId(['name' => 'Cliente de prueba']);
        $this->serviceId = DB::table('services')->insertGetId(['name' => 'Software personalizado']);
    }

    public function test_tag_crud_and_assignment_support_clearing_all_tags(): void
    {
        $controller = new licenses_controller();
        $licenseId = $this->createLicense('Licencia editable');

        $created = $controller->add_tag(Request::create('/', 'POST', ['name' => '  Diseño   UX  ']));
        $this->assertSame(1, $created['status']);
        $tagId = (int) $created['tag']->id;
        $this->assertSame('Diseño UX', $created['tag']->name);

        $updated = $controller->update_tag(Request::create('/', 'POST', [
            'id' => $tagId,
            'name' => 'Diseño de producto',
        ]));
        $this->assertSame(1, $updated['status']);
        $this->assertSame('diseno-de-producto', $updated['tag']->slug);

        $assigned = $controller->sync_license_tags(Request::create('/', 'POST', [
            'license_id' => $licenseId,
            'tag_ids' => json_encode([$tagId]),
        ]));
        $this->assertSame(1, $assigned['status']);
        $this->assertSame([$tagId], $assigned['tags']->pluck('id')->map(fn($id) => (int) $id)->all());

        $cleared = $controller->sync_license_tags(Request::create('/', 'POST', [
            'license_id' => $licenseId,
            'tag_ids' => '[]',
        ]));
        $this->assertSame(1, $cleared['status']);
        $this->assertSame(0, DB::table('license_tag_license')->where('license_id', $licenseId)->count());

        $deleted = $controller->delete_tag(Request::create('/', 'POST', ['id' => $tagId]));
        $this->assertSame(1, $deleted['status']);
        $this->assertSame(0, DB::table('license_tags')->where('id', $tagId)->count());
    }

    public function test_license_list_filter_matches_selected_tags_and_untagged_licenses(): void
    {
        $controller = new licenses_controller();
        $tagA = $this->createTag('Marketing', 'marketing');
        $tagB = $this->createTag('Software', 'software');
        $licenseA = $this->createLicense('Licencia A');
        $licenseB = $this->createLicense('Licencia B');
        $untaggedLicense = $this->createLicense('Licencia sin etiqueta');
        $this->attachTag($licenseA, $tagA);
        $this->attachTag($licenseB, $tagB);

        $response = $controller->get_page(Request::create('/', 'POST', [
            'pagination' => ['page' => 1, 'per_page' => 10],
            'search' => '',
            'state' => '',
            'tag_ids' => [$tagA],
            'include_untagged' => 'true',
        ]));

        $this->assertSame(1, $response['status']);
        $ids = collect($response['licenses'])->pluck('id')->map(fn($id) => (int) $id)->sort()->values()->all();
        $expected = [$licenseA, $untaggedLicense];
        sort($expected);
        $this->assertSame($expected, $ids);

        $unfilteredResponse = $controller->get_page(Request::create('/', 'POST', [
            'pagination' => ['page' => 1, 'per_page' => 10],
            'search' => '',
            'state' => '',
            'include_untagged' => 'false',
        ]));
        $this->assertSame(1, $unfilteredResponse['status']);
        $this->assertCount(3, $unfilteredResponse['licenses']);
    }

    private function createLicense(string $name): int
    {
        return DB::table('licenses')->insertGetId([
            'client_id' => $this->clientId,
            'name' => $name,
            'service_id' => $this->serviceId,
            'value' => 1000,
            'active' => true,
            'type' => 1,
            'recurrence_months' => 1,
            'unique_id' => 'LICENSE-'.$name,
            'remaining_days' => 0,
            'days_to_expire' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createTag(string $name, string $slug): int
    {
        return DB::table('license_tags')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attachTag(int $licenseId, int $tagId): void
    {
        DB::table('license_tag_license')->insert([
            'license_id' => $licenseId,
            'tag_id' => $tagId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
