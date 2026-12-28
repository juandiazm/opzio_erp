<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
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
            $table->foreign('license_id')->references('id')->on('licenses')->cascadeOnDelete();
            $table->foreign('tag_id')->references('id')->on('license_tags')->cascadeOnDelete();
        });

        $now = now();
        $tagIds = [];
        foreach ([
            ['name' => 'Nini', 'slug' => 'nini'],
            ['name' => 'Software', 'slug' => 'software'],
            ['name' => 'Marketing', 'slug' => 'marketing'],
            ['name' => 'Diseño', 'slug' => 'diseno'],
        ] as $tag) {
            $tagIds[$tag['slug']] = DB::table('license_tags')->insertGetId([
                'name' => $tag['name'],
                'slug' => $tag['slug'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $licenses = DB::table('licenses as l')
            ->join('services as s', 's.id', '=', 'l.service_id')
            ->select('l.id', 'l.name', 's.name as service_name')
            ->get();

        foreach ($licenses as $license) {
            $name = $this->normalize($license->name);
            $service = $this->normalize($license->service_name);
            $matchedTags = [];

            $isNiniPos = str_contains($service, 'software de facturacion p o s')
                && str_contains($name, 'nini');

            if ($isNiniPos) {
                $matchedTags[] = 'nini';
            }

            if (!$isNiniPos && (
                $this->containsAny($service, [
                    'software personalizado',
                    'software de facturacion p o s',
                    'paginas web',
                    'tienda virtual',
                    'aplicativo movil',
                    'gestion operativa app',
                    'soporte de aplicaciones',
                    'administracion hosting',
                    'insumo tecnologico',
                    'consultoria en i t',
                ]) || $this->containsAny($name, [
                    'software',
                    'aplicativo',
                    'pagina web',
                    'tienda virtual',
                    'modulo shopify',
                    'hosting',
                    'dominio',
                    'infraestructura web',
                ]) || $service === 'app'
            )) {
                $matchedTags[] = 'software';
            }

            if ($this->containsAny($service, [
                'ads pauta estrategia',
                'contenido redes sociales',
                'pautas ads meta estrategia',
            ]) || $this->containsAny($name, [
                'marketing',
                'meta y ads',
                'meta ads',
                'pauta',
                'redes sociales',
                'contenido mensual rs',
                'estrategia y contenido',
            ])) {
                $matchedTags[] = 'marketing';
            }

            if ($this->containsAny($service, [
                'diseno ux ui',
                'servicios de diseno',
            ]) || $this->containsAny($name, [
                'diseno',
                'ux ui',
                'identidad visual',
                'diseno grafico',
                'logo',
            ])) {
                $matchedTags[] = 'diseno';
            }

            foreach (array_unique($matchedTags) as $tagSlug) {
                DB::table('license_tag_license')->insertOrIgnore([
                    'license_id' => $license->id,
                    'tag_id' => $tagIds[$tagSlug],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function normalize(?string $value): string
    {
        $ascii = Str::ascii(mb_strtolower((string) $value));
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');
    }

    private function containsAny(string $value, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (str_contains($value, trim($pattern))) {
                return true;
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::dropIfExists('license_tag_license');
        Schema::dropIfExists('license_tags');
    }
};
