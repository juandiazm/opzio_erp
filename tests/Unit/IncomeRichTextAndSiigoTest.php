<?php

namespace Tests\Unit;

use App\Models\client;
use App\Models\income;
use App\Models\income_license;
use App\Support\SanitizedHtml;
use App\traits\incomes_trait;
use Tests\TestCase;

class IncomeRichTextAndSiigoTest extends TestCase
{
    public function test_rich_text_is_sanitized_and_keeps_allowed_formatting(): void
    {
        $html = SanitizedHtml::clean('<p><strong>Servicio</strong> <script>alert(1)</script><a href="javascript:alert(2)">ver</a></p>');

        $this->assertStringContainsString('<strong>Servicio</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertSame('Servicio ver', SanitizedHtml::plainText($html));
    }

    public function test_incomplete_client_is_not_ready_for_siigo(): void
    {
        $client = new client([
            'name' => 'Cliente de prueba',
            'identification' => '900123456-1',
            'email' => '',
            'phone' => null,
            'address' => '',
        ]);

        $this->assertFalse($client->isReadyForSiigo());
        $this->assertSame(['correo', 'teléfono', 'dirección'], $client->siigo_missing_fields);
    }

    public function test_siigo_invoice_is_deferred_for_incomplete_client(): void
    {
        $income = new income();
        $income->state = 2;
        $income->client_id = 1;
        $income->setRelation('client', new client([
            'name' => 'Cliente de prueba',
            'identification' => '900123456-1',
            'email' => '',
            'phone' => null,
            'address' => '',
        ]));
        $owner = new class {
            use incomes_trait;
        };

        $response = $owner->Income_CreateSiigoInvoice($income);

        $this->assertSame(0, $response['status']);
        $this->assertSame(['correo', 'teléfono', 'dirección'], $response['data']['missing_fields']);
    }

    public function test_siigo_invoice_prefers_full_order_description_and_prefixes_service_name(): void
    {
        $income = new income();
        $income->state = 2;
        $income->id = 1;
        $income->client_id = 1;
        $income->client_identification = '900123456-1';
        $income->description = 'Descripción resumida';
        $income->setAttribute('description_html', '<p>Alcance completo: integración y automatización de procesos.</p>');
        $income->total = 150;
        $income->cutoff_date = '2026-11-30';
        $income->setRelation('client', new client([
            'name' => 'Cliente de prueba',
            'identification' => '900123456-1',
            'email' => 'cliente@example.com',
            'phone' => '3001234567',
            'address' => 'Calle 1 # 2-3',
            'siigo_id' => 'siigo-client-id',
        ]));

        $owner = new class {
            use incomes_trait;

            public $licenses = [];
            public $itemsSentToSiigo = [];

            public function Income_GetIncomeLicenses($income_id)
            {
                return ['data' => $this->licenses[$income_id] ?? []];
            }

            public function SiigoNew_CreateNewElectronicBill(...$arguments)
            {
                $this->itemsSentToSiigo = $arguments[3];

                return [
                    'status' => 0,
                    'message' => 'Captured by test',
                    'data' => [],
                ];
            }
        };
        $owner->licenses = [
            1 => [
                (new income_license())->forceFill([
                    'value' => 100,
                    'service_id' => 1,
                    'service_name' => 'Consultoría',
                    'license_name' => 'Paquete de implementación',
                    'description' => 'Configuración y puesta en marcha de la solución',
                    'description_html' => '<p>Configuración y <strong>puesta en marcha</strong> de la solución</p>',
                    'tax_value' => 0,
                ]),
                (new income_license())->forceFill([
                    'value' => 50,
                    'service_id' => 2,
                    'service_name' => 'Soporte',
                    'license_name' => 'Bolsa de horas',
                    'description' => '',
                    'tax_value' => 0,
                ]),
            ],
        ];

        $owner->Income_CreateSiigoInvoice($income);

        $this->assertSame([
            'Consultoría - Alcance completo: integración y automatización de procesos.',
            'Soporte - Alcance completo: integración y automatización de procesos.',
        ], array_column($owner->itemsSentToSiigo, 'description'));

        $income->description = '';
        $income->setAttribute('description_html', '');
        $owner->Income_CreateSiigoInvoice($income);

        $this->assertSame([
            'Consultoría - Configuración y puesta en marcha de la solución',
            'Soporte - Bolsa de horas',
        ], array_column($owner->itemsSentToSiigo, 'description'));
    }
}