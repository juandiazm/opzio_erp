<div class="tab-pane fade" id="github-executions" role="tabpanel" aria-labelledby="github-executions-tab">
    <div class="github-content-grid github-executions-layout">
        <section class="github-panel">
            <div class="github-panel-heading github-panel-heading-filters">
                <div><h2>Ejecuciones</h2><p>Seguimiento de fases, ramas, intentos y pipelines.</p></div>
                <div class="github-filter-row github-list-filters">
                    <input data-github-execution-search type="search" placeholder="Buscar HU o resumen" aria-label="Buscar ejecuciones">
                    <select data-github-execution-filter aria-label="Filtrar ejecuciones"><option value="">Todos los estados</option><option value="awaiting_approval">Esperando aprobacion</option><option value="developing">Desarrollando</option><option value="waiting_quality_review">Esperando QA</option><option value="quality_feedback">Feedback</option><option value="blocked">Bloqueadas</option><option value="completed">Completadas</option></select>
                    <details class="github-more-filters">
                        <summary class="github-more-filters-toggle" aria-label="Mostrar filtros adicionales" title="Más filtros"><i class="fa-light fa-ellipsis-vertical" aria-hidden="true"></i><span class="visually-hidden">Más filtros</span></summary>
                        <div class="github-more-filters-menu">
                            <label class="github-more-filter-field"><span>Fase</span><select data-github-execution-phase aria-label="Filtrar fase"><option value="">Todas las fases</option></select></label>
                        </div>
                    </details>
                    <span class="github-filter-count" data-github-execution-count>0</span>
                </div>
            </div>
            <div class="github-table-wrap"><table class="table github-table github-executions-table"><thead><tr><th>HU</th><th>Proyecto</th><th>Agente</th><th>Estado</th><th>Fase</th><th>Branch</th><th>Intentos</th><th>QA/Main</th><th>Actividad</th><th></th></tr></thead><tbody data-github-executions><tr><td colspan="10" class="github-empty">Cargando ejecuciones...</td></tr></tbody></table></div>
            <ul class="pagination pagination-sm justify-content-end px-0 mx-0 d-flex github-pagination" data-github-execution-pagination role="navigation" aria-label="Paginación de ejecuciones"></ul>
        </section>
        <section class="github-panel github-execution-detail" data-github-execution-detail hidden>
            <div class="github-panel-heading"><div><span class="github-kicker">Trazabilidad</span><h2 data-github-execution-detail-title>Detalle</h2></div><div><button class="github-icon-button" type="button" data-github-execution-detail-restart title="Reiniciar flujo"><i class="fa-light fa-rotate-left"></i></button><button class="github-icon-button" type="button" data-github-execution-detail-reject hidden title="Marcar como rechazada"><i class="fa-light fa-ban"></i></button><button class="github-icon-button" type="button" data-github-execution-close title="Cerrar detalle"><i class="fa-light fa-xmark"></i></button></div></div>
            <div class="github-detail-summary" data-github-execution-summary></div>
            <div class="github-event-timeline" data-github-execution-events></div>
        </section>
    </div>
</div>