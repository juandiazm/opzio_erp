<!-- Tab List -->
<div class="tab-pane fade show active" id="nav-list" role="tabpanel" aria-labelledby="nav-home-tab">
    <div id="license-list-container" class="scrollable">
        <div id="search-list-container">
            <div id="search-list-input-contaner" class="d-flex justify-content-center align-self-center">
                <p class="align-self-center" id="search-list-title">Buscar</p>
                <input type="text" id="search-list-input" class="form-control align-self-center" autofocus placeholder="Buscar..." autofocus>
            </div>
            <div id="state-list-input-contaner" class="d-flex justify-content-center align-self-center">
                <p class="align-self-center" id="state-list-title">Estado</p>
                <select class="form-select align-self-center" id="state-list-input" aria-label="Default select example">
                    <option value="">Todas</option>
                    <option value="1" selected>Activa</option>
                    <option value="0">Inactiva</option>
                </select>
            </div>
            <div id="license-tag-filter-container" class="dropdown align-self-center">
                <button
                    class="license-tag-filter-toggle"
                    id="license-tag-filter-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
                    data-bs-auto-close="outside"
                    aria-expanded="false"
                    aria-controls="license-tag-filter-menu"
                    aria-label="Filtrar por etiqueta"
                >
                    <span class="license-tag-filter-copy">
                        <span class="license-tag-filter-title">Etiquetas</span>
                        <span class="license-tag-filter-summary" id="license-tag-filter-summary">Todas las etiquetas</span>
                    </span>
                    <i class="fa-solid fa-chevron-down license-tag-filter-chevron" aria-hidden="true"></i>
                </button>
                <div class="dropdown-menu license-tag-filter-menu" id="license-tag-filter-menu" aria-labelledby="license-tag-filter-toggle">
                    <div class="license-tag-filter-menu-header">
                        <span>Filtrar por etiqueta</span>
                        <button type="button" class="license-tag-filter-select-all" id="license-tag-filter-select-all">
                            <i class="fa-solid fa-check-double" aria-hidden="true"></i> Seleccionar todas
                        </button>
                    </div>
                    <div id="license-tag-filter-options"></div>
                    <div class="license-tag-filter-menu-footer">
                        <button type="button" class="license-tag-filter-manage" id="license-tag-manager-open">
                            <i class="fa-solid fa-tags" aria-hidden="true"></i> Administrar etiquetas
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <table id="license-list-table" class="table table-hover table-sm align-middle w-100 erp-data-table">
            <thead id="license-list-table-header">
                <tr>
                    <th scope="col" class="columns-identity text-start">Licencia</th>
                    <th scope="col" class="columns-service text-start">Servicio</th>
                    <th scope="col" class="columns-value text-end">Valor</th>
                    <th scope="col" class="columns-validity text-center">Vigencia</th>
                    <th scope="col" class="columns-state text-center">Estado</th>
                    <th scope="col" class="columns-tags text-start">Etiquetas</th>
                    <th scope="col" class="columns-actions text-end">Acciones</th>
                </tr>
            </thead>
            <tbody id="license-list-table-body">
            </tbody>
        </table>
    </div>
    <ul id="db-pagination" class="pagination pagination-sm justify-content-end px-0 mx-0 d-flex"></ul>

    <div class="modal fade" id="license-tag-assignment-modal" tabindex="-1" aria-labelledby="license-tag-assignment-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content license-tags-modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="license-tag-assignment-title">Etiquetas de la licencia</h5>
                        <p class="license-tag-assignment-license-name" id="license-tag-assignment-license-name"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="license-tag-assignment-options" id="license-tag-assignment-options"></div>
                    <p class="license-tag-manager-description">Puedes crear o modificar etiquetas desde el filtro de etiquetas del listado.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="license-tag-assignment-save">Guardar etiquetas</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="license-tag-manager-modal" tabindex="-1" aria-labelledby="license-tag-manager-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content license-tags-modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="license-tag-manager-title">Administrar etiquetas</h5>
                        <p class="license-tag-manager-description">Crea, renombra o elimina etiquetas de licencias.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="license-tag-new-name">Nueva etiqueta</label>
                    <div class="input-group license-tag-create-form">
                        <input type="text" class="form-control" id="license-tag-new-name" maxlength="100" placeholder="Ej. Soporte">
                        <button type="button" class="btn btn-primary" id="license-tag-create">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i> Crear
                        </button>
                    </div>
                    <div class="license-tag-manager-list" id="license-tag-manager-list"></div>
                </div>
            </div>
        </div>
    </div>
</div>