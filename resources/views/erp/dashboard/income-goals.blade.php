<div class="row-container dashboard-goals-row">
    <section class="segment-container income-goals-segment" aria-labelledby="income-goals-title">
        @php($incomeGoalReferenceMonth = now()->format('Y-m'))
        <div class="income-goals-header">
            <div>
                <h1 class="segment-title" id="income-goals-title">Metas de ingreso<i class="tooltip-icon fa-regular fa-circle-question" title="Mostramos el estado de las metas como si estuviéramos en el mes seleccionado."></i></h1>
                <p class="income-goals-subtitle">Estado de las metas al mes seleccionado</p>
            </div>
            <div class="income-goals-header-actions">
                <span class="income-goals-count">0 metas</span>
                <span class="income-goals-loading-slot" aria-hidden="true">
                    <i class="fa-duotone fa-spinner-third fa-spin"></i>
                </span>
                <div class="input-date-range-container">
                    <input type="month" id="income-goals-month" class="segment-month" value="{{ $incomeGoalReferenceMonth }}" max="{{ $incomeGoalReferenceMonth }}" aria-label="Mes de consulta de metas">
                </div>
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