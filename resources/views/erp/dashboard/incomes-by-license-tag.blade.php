<div class="row-container dashboard-license-tag-income-row">
    <div class="segment-container incomes-by-license-tag-segment">
        <div class="segment-header">
            <h1 class="segment-title">Distribución de Ingresos por Etiqueta<i class="tooltip-icon fa-regular fa-circle-question" title="Los pagos se reparten entre las licencias de cada ingreso y, si una licencia tiene varias etiquetas, su parte se divide entre ellas. Los ingresos sin etiquetas se muestran como Sin etiqueta."></i></h1>
            <div class="input-date-range-container">
                <input type="month" id="incomes-by-license-tag-month-from-input" class="segment-month incomes-by-license-tag-input" value="{{ \Carbon\Carbon::now()->subMonths(6)->format('Y-m') }}">
                <input type="month" id="incomes-by-license-tag-month-to-input" class="segment-month incomes-by-license-tag-input" value="{{ \Carbon\Carbon::now()->format('Y-m') }}">
            </div>
        </div>
        <div class="incomes-by-client-total-container">
            <p class="incomes-by-client-total incomes-by-license-tag-total">Total: $0</p>
        </div>
        <div class="incomes-by-client-content">
            <canvas id="incomes-by-license-tag-graph"></canvas>
        </div>
    </div>
</div>
