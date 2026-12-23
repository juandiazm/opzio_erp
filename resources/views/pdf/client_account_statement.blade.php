<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estado de cuenta</title>
    <style>
        @page { size: A4 landscape; margin: 14mm 12mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #0F172A; font-family: Arial, sans-serif; font-size: 9px; }
        #general-container { width: 100%; }
        .header { display: table; width: 100%; margin-bottom: 12px; padding-bottom: 11px; border-bottom: 2px solid #220245; }
        .header-cell { display: table-cell; vertical-align: middle; }
        .logo-cell { width: 20%; }
        .logo-cell img { width: 175px; max-width: 95%; }
        .company-cell { width: 38%; color: #475569; font-size: 10px; line-height: 1.5; }
        .company-name { margin: 0 0 3px; color: #220245; font-size: 13px; font-weight: bold; }
        .report-cell { width: 42%; padding: 9px 12px; border: 1px solid #220245; text-align: right; }
        .report-cell h1 { margin: 0 0 5px; color: #220245; font-size: 15px; }
        .report-cell p { margin: 2px 0; color: #334155; font-size: 9px; }
        .client-panel { display: table; width: 100%; margin-bottom: 12px; padding: 10px 12px; border: 1px solid #D4D4C8; }
        .client-panel-cell { display: table-cell; vertical-align: top; }
        .client-panel-cell h2 { margin: 0 0 5px; color: #220245; font-size: 10px; text-transform: uppercase; }
        .client-data { width: 62%; }
        .client-data p, .statement-data p { margin: 2px 0; color: #475569; font-size: 9px; }
        .statement-data { width: 38%; text-align: right; }
        .summary { width: 100%; margin-bottom: 14px; border-collapse: separate; border-spacing: 7px 0; }
        .summary td { width: 33.33%; padding: 9px 11px; border: 1px solid #D4D4C8; vertical-align: top; }
        .summary-label { display: block; margin-bottom: 4px; color: #64748B; font-size: 8px; font-weight: bold; text-transform: uppercase; }
        .summary-value { color: #220245; font-size: 14px; font-weight: bold; }
        .summary .overdue-card { border: 1px solid #B42318; background: #FEF2F2; }
        .summary .overdue-card .summary-value { color: #B42318; }
        .section { margin-top: 12px; page-break-inside: auto; }
        .section-title { margin: 0; padding: 8px 10px; color: #220245; border: 1px solid #D4D4C8; border-bottom: 0; font-size: 10px; text-transform: uppercase; }
        .section-title.overdue { color: #FFFFFF; border-color: #9B1C1C; background: #9B1C1C; }
        .section-note { margin: 0; padding: 6px 9px; color: #7F1D1D; border: 1px solid #FECACA; border-bottom: 0; background: #FFF7F7; font-size: 8px; }
        .invoice-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .invoice-table th { padding: 6px 5px; color: #220245; border: 1px solid #D4D4C8; background: #F7F7F2; font-size: 7.5px; text-align: left; text-transform: uppercase; }
        .section.overdue .invoice-table th { color: #FFFFFF; border-color: #9B1C1C; background: #9B1C1C; }
        .invoice-table td { padding: 6px 5px; color: #334155; border: 1px solid #E2E8F0; font-size: 7.5px; line-height: 1.35; vertical-align: top; overflow-wrap: anywhere; }
        .invoice-table tr { page-break-inside: avoid; }
        .invoice-table .number, .invoice-table .date, .invoice-table .days { text-align: center; }
        .invoice-table .money { text-align: right; white-space: nowrap; }
        .invoice-table .balance { color: #220245; font-weight: bold; }
        .section.overdue .invoice-table .balance { color: #B42318; }
        .empty-row td { padding: 12px; color: #64748B; text-align: center; }
        .section-total { padding: 8px 10px; color: #334155; border: 1px solid #D4D4C8; border-top: 0; text-align: right; font-size: 9px; }
        .section.overdue .section-total { color: #9B1C1C; background: #FEF2F2; font-weight: bold; }
        .footer { margin-top: 18px; padding-top: 8px; color: #64748B; border-top: 1px solid #D4D4C8; font-size: 8px; }
        .footer strong { color: #220245; }
    </style>
</head>
<body>
    @php
        $statementDate = \Carbon\Carbon::parse($Data['statement']['statement_date'])->format('d/m/Y');
        $formatAmount = function ($amount) {
            return '$ '.number_format((float) $amount, 2, ',', '.');
        };
        $sections = [
            [
                'title' => '1. Facturas vencidas',
                'tone' => 'overdue',
                'incomes' => $Data['statement']['overdue_incomes'],
                'total' => $Data['statement']['overdue_total'],
            ],
            [
                'title' => '2. Facturas pendientes y no vencidas',
                'tone' => 'pending',
                'incomes' => $Data['statement']['pending_incomes'],
                'total' => $Data['statement']['not_overdue_total'],
            ],
        ];
    @endphp
    <div id="general-container">
        <header class="header">
            <div class="header-cell logo-cell">
                <img src="{{ $Data['public_path'].'images/opzio-logo-wide-purple.jpg' }}" alt="Opzio S.A.S">
            </div>
            <div class="header-cell company-cell">
                <p class="company-name">Opzio S.A.S</p>
                <div>NIT: 902.086.745-1</div>
                <div>Bogotá D.C., Colombia</div>
                <div>opzio.co</div>
            </div>
            <div class="header-cell report-cell">
                <h1>ESTADO DE CUENTA</h1>
                <p><strong>Fecha de generación:</strong> {{ $statementDate }}</p>
                <p><strong>Facturas aprobadas pendientes:</strong> {{ $Data['statement']['invoice_count'] }}</p>
                <p><strong>Valores:</strong> Pesos colombianos (COP)</p>
            </div>
        </header>

        <section class="client-panel">
            <div class="client-panel-cell client-data">
                <h2>Datos del cliente</h2>
                <p><strong>Nombre:</strong> {{ $Data['client']->name.($Data['client']->lastname ? ' '.$Data['client']->lastname : '') }}</p>
                <p><strong>Identificación:</strong> {{ $Data['client']->identification }}</p>
                <p><strong>Dirección:</strong> {{ $Data['client']->address ?: 'No registrada' }}</p>
                <p><strong>Teléfono:</strong> {{ $Data['client']->phone ?: 'No registrado' }} &nbsp; <strong>Correo:</strong> {{ $Data['client']->email ?: 'No registrado' }}</p>
                <p><strong>País:</strong> {{ data_get($Data['client'], 'country.name', 'No registrado') }}</p>
            </div>
            <div class="client-panel-cell statement-data">
                <h2>Detalle del corte</h2>
                <p><strong>Facturas vencidas:</strong> {{ count($Data['statement']['overdue_incomes']) }}</p>
                <p><strong>Pendientes sin vencer:</strong> {{ count($Data['statement']['pending_incomes']) }}</p>
                <p><strong>Facturas aprobadas pendientes:</strong> {{ $Data['statement']['invoice_count'] }}</p>
            </div>
        </section>

        <table class="summary" aria-label="Totales del estado de cuenta">
            <tr>
                <td>
                    <span class="summary-label">Cartera pendiente</span>
                    <span class="summary-value">{{ $formatAmount($Data['statement']['pending_total']) }} COP</span>
                </td>
                <td class="overdue-card">
                    <span class="summary-label">Saldo vencido</span>
                    <span class="summary-value">{{ $formatAmount($Data['statement']['overdue_total']) }} COP</span>
                </td>
                <td>
                    <span class="summary-label">Saldo por vencer</span>
                    <span class="summary-value">{{ $formatAmount($Data['statement']['not_overdue_total']) }} COP</span>
                </td>
            </tr>
        </table>

        @foreach($sections as $section)
            <section class="section {{ $section['tone'] }}">
                <h2 class="section-title {{ $section['tone'] }}">{{ $section['title'] }}</h2>
                @if($section['tone'] === 'overdue')
                    <p class="section-note">La mora se calcula desde la fecha de pago oportuno hasta la fecha de generación. La fecha de corte determina si la factura está vencida.</p>
                @endif
                <table class="invoice-table">
                    <thead>
                        <tr>
                            <th style="width: 9%;">Factura</th>
                            <th style="width: 18%;">Concepto</th>
                            <th style="width: 8%;">Emisión</th>
                            <th style="width: 9%;">Pago oportuno</th>
                            <th style="width: 9%;">Fecha corte</th>
                            <th style="width: 7%;">Mora</th>
                            <th style="width: 12%;">Valor</th>
                            <th style="width: 12%;">Abonado</th>
                            <th style="width: 12%;">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($section['incomes'] as $income)
                            <tr>
                                <td class="number">{{ $income['number'] }}</td>
                                <td>{{ $income['description'] !== '' ? $income['description'] : 'Sin descripción' }}</td>
                                <td class="date">{{ $income['issue_date'] ? \Carbon\Carbon::parse($income['issue_date'])->format('d/m/Y') : '—' }}</td>
                                <td class="date">{{ $income['timely_payment'] ? \Carbon\Carbon::parse($income['timely_payment'])->format('d/m/Y') : '—' }}</td>
                                <td class="date">{{ $income['cutoff_date'] ? \Carbon\Carbon::parse($income['cutoff_date'])->format('d/m/Y') : '—' }}</td>
                                <td class="days">{{ $section['tone'] === 'overdue' ? $income['days_overdue'].' días' : '—' }}</td>
                                <td class="money">{{ $formatAmount($income['total_amount']) }}</td>
                                <td class="money">{{ $formatAmount($income['paid_amount']) }}</td>
                                <td class="money balance">{{ $formatAmount($income['balance_pending']) }}</td>
                            </tr>
                        @empty
                            <tr class="empty-row">
                                <td colspan="9">No hay facturas {{ $section['tone'] === 'overdue' ? 'vencidas' : 'pendientes sin vencer' }} a la fecha de generación.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="section-total">
                    Total de la sección: <strong>{{ $formatAmount($section['total']) }} COP</strong>
                </div>
            </section>
        @endforeach

        <footer class="footer">
            <strong>Departamento Contable</strong> · contabilidad@opzio.co · Opzio S.A.S. · NIT 902.086.745-1.
            Estado generado con base en facturas aprobadas y sus abonos/pagos aceptados al {{ $statementDate }}.
        </footer>
    </div>
</body>
</html>
