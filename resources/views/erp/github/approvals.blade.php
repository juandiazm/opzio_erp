<div class="tab-pane fade" id="github-approvals" role="tabpanel" aria-labelledby="github-approvals-tab">
    <section class="github-panel">
        <div class="github-panel-heading github-panel-heading-filters">
            <div><h2>Solicitudes de aprobacion</h2><p>La automatizacion solo comienza despues de una decision validada por un supervisor.</p></div>
            <div class="github-filter-row github-list-filters">
                <input data-github-approval-search type="search" placeholder="Buscar HU, resumen o proyecto" aria-label="Buscar aprobaciones">
                <select data-github-approval-filter aria-label="Filtrar aprobaciones"><option value="">Todos</option><option value="pending">Pendientes</option><option value="approved">Aprobadas</option><option value="rejected">Rechazadas</option><option value="discarded">Descartadas</option><option value="expired">Expiradas</option><option value="blocked">Bloqueadas</option></select>
                <details class="github-more-filters">
                    <summary class="github-more-filters-toggle" aria-label="Mostrar filtros adicionales" title="Más filtros"><i class="fa-light fa-ellipsis-vertical" aria-hidden="true"></i><span class="visually-hidden">Más filtros</span></summary>
                    <div class="github-more-filters-menu">
                        <label class="github-more-filter-field"><span>Tipo de solicitud</span><select data-github-approval-type aria-label="Filtrar tipo de issue"><option value="">Todos los tipos</option></select></label>
                    </div>
                </details>
                <span class="github-filter-count" data-github-approval-count>0</span>
            </div>
        </div>
        <p class="github-status-message github-approval-status-message" data-github-approval-status role="status" aria-live="polite"></p>
        <div class="github-table-wrap"><table class="table github-table github-approvals-table"><thead><tr><th>HU</th><th>Proyecto</th><th>Tipo</th><th>Estado Jira</th><th>Decision</th><th>SP</th><th>Agente</th><th>Creada</th><th>Vence</th><th>Acciones</th></tr></thead><tbody data-github-approvals><tr><td colspan="10" class="github-empty">Cargando aprobaciones...</td></tr></tbody></table></div>
        <ul class="pagination pagination-sm justify-content-end px-0 mx-0 d-flex github-pagination" data-github-approval-pagination role="navigation" aria-label="Paginación de aprobaciones"></ul>
    </section>
</div>