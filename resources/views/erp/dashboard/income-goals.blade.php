<div class="row-container dashboard-goals-row">
    <section class="segment-container income-goals-segment" aria-labelledby="income-goals-title">
        @php($lastClosedIncomeGoalMonth = now()->startOfMonth()->subDay()->format('Y-m'))
        <div class="income-goals-header">
            <div>
                <h1 class="segment-title" id="income-goals-title">Metas de ingreso<i class="tooltip-icon fa-regular fa-circle-question" title="Mostramos las metas cuyo ciclo cerró en el mes seleccionado y sus ingresos reales."></i></h1>
                <p class="income-goals-subtitle">Cumplimiento de ciclos cerrados</p>
            </div>
            <div class="income-goals-header-actions">
                <label for="income-goals-month">Mes de cumplimiento</label>
                <input type="month" id="income-goals-month" class="income-goals-month-input form-control" value="{{ $lastClosedIncomeGoalMonth }}" max="{{ $lastClosedIncomeGoalMonth }}">
                <span class="income-goals-count">0 metas cerradas</span>
            </div>
        </div>
        <div class="income-goals-grid" aria-live="polite">
            <div class="income-goals-state">
                <i class="fa-duotone fa-spinner-third fa-spin" aria-hidden="true"></i>
                <span>Cargando metas</span>
            </div>
        </div>
    </section>
</div>