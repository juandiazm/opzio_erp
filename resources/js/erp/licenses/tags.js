import { licenseState } from './state.js';
import { escapeHtml } from '../notifications/shared.js';
import { getLicenseTagTone } from './tag-colors.js';

function renderTagChip(tag){
    const tone = getLicenseTagTone(tag.id);
    return '<span class="license-tag-chip license-tag-tone-'+tone+'">'+escapeHtml(tag.name)+'</span>';
}

function renderTagFilterSummary(){
    const options = $('.license-tag-filter');
    const selected = options.filter(':checked');
    let summary = 'Todas las etiquetas';

    if(selected.length === 1){
        if(String(selected.first().val()) === 'none'){
            summary = 'Sin etiqueta';
        }else{
            const selectedTag = licenseState.licenseTags.find((tag) => String(tag.id) === String(selected.first().val()));
            summary = selectedTag ? selectedTag.name : '1 etiqueta';
        }
    }else if(selected.length > 1 && selected.length < options.length){
        summary = selected.length+' filtros seleccionados';
    }

    $('#license-tag-filter-summary').text(summary);
    $('#license-tag-filter-toggle').attr('aria-label', 'Filtrar por etiqueta: '+summary);
}

export function renderTagFilter(){
    const filter = licenseState.tagFilter;
    const selectedIds = filter ? new Set(filter.tagIds.map(String)) : null;
    let content = licenseState.licenseTags.map((tag) => {
        const checked = selectedIds === null || selectedIds.has(String(tag.id));
        return '<label class="license-tag-filter-option"><input class="form-check-input license-tag-filter" type="checkbox" value="'+escapeHtml(tag.id)+'"'+(checked ? ' checked' : '')+'><span>'+renderTagChip(tag)+'</span></label>';
    }).join('');
    const noTagChecked = selectedIds === null || Boolean(filter.includeUntagged);
    content += '<label class="license-tag-filter-option"><input class="form-check-input license-tag-filter" type="checkbox" value="none"'+(noTagChecked ? ' checked' : '')+'><span class="license-tag-filter-unassigned">Sin etiqueta</span></label>';
    $('#license-tag-filter-options').html(content);
    renderTagFilterSummary();
}

export function getTagFilterData(){
    if(licenseState.tagFilter === null){
        return {tag_ids: [], include_untagged: false};
    }
    return {
        tag_ids: licenseState.tagFilter.tagIds,
        include_untagged: licenseState.tagFilter.includeUntagged,
    };
}

export function updateTagFilterFromInputs(){
    const options = $('.license-tag-filter');
    let selected = options.filter(':checked');
    if(selected.length === 0){
        options.prop('checked', true);
        selected = options;
    }

    if(selected.length === options.length){
        licenseState.tagFilter = null;
    }else{
        licenseState.tagFilter = {
            tagIds: selected.not('[value="none"]').map(function(){ return String($(this).val()); }).get(),
            includeUntagged: selected.filter('[value="none"]').length > 0,
        };
    }
    renderTagFilterSummary();
}

export function selectAllTagFilters(){
    $('.license-tag-filter').prop('checked', true);
    licenseState.tagFilter = null;
    renderTagFilterSummary();
}

function renderTagManagerList(){
    const list = $('#license-tag-manager-list');
    if(!list.length) return;
    if(licenseState.licenseTags.length === 0){
        list.html('<p class="license-tag-empty-state">Todavía no hay etiquetas. Crea la primera arriba.</p>');
        return;
    }

    const rows = licenseState.licenseTags.map((tag) => {
        return '<div class="license-tag-manager-row" data-tag-id="'+escapeHtml(tag.id)+'"><input type="text" class="form-control license-tag-management-name" maxlength="100" value="'+escapeHtml(tag.name)+'" aria-label="Nombre de la etiqueta '+escapeHtml(tag.name)+'"><button type="button" class="license-tag-management-update" title="Guardar nombre" aria-label="Guardar etiqueta '+escapeHtml(tag.name)+'"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i></button><button type="button" class="license-tag-management-delete" title="Eliminar etiqueta" aria-label="Eliminar etiqueta '+escapeHtml(tag.name)+'"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button></div>';
    }).join('');
    list.html(rows);
}

function loadLicenseTags(onLoaded, forceReload = false){
    if(licenseState.licenseTagsLoaded && !forceReload){
        renderTagFilter();
        if(onLoaded) onLoaded();
        return;
    }

    PostMethodFunction('/admin/licenses/tags/get-all', {}, null, function(response){
        if(!Array.isArray(response.tags)){
            alertWarning('No se pudo cargar la lista de etiquetas.');
            return;
        }

        licenseState.licenseTags = response.tags;
        licenseState.licenseTagsLoaded = true;
        if(licenseState.tagFilter !== null){
            const validIds = new Set(licenseState.licenseTags.map((tag) => String(tag.id)));
            licenseState.tagFilter.tagIds = licenseState.tagFilter.tagIds.filter((id) => validIds.has(String(id)));
            if(licenseState.tagFilter.tagIds.length === 0 && !licenseState.tagFilter.includeUntagged){
                licenseState.tagFilter = null;
            }
        }
        renderTagFilter();
        renderTagManagerList();
        if(onLoaded) onLoaded();
    }, null);
}

export function getLicenseTags(onLoaded){
    loadLicenseTags(onLoaded);
}

function refreshLicenseTags(onUpdated){
    loadLicenseTags(function(){
        renderTagManagerList();
        if(onUpdated) onUpdated();
    }, true);
}

export function renderLicenseTagsCell(license){
    const licenseTags = Array.isArray(license.tags) ? license.tags : [];
    const visibleTags = licenseTags.slice(0, 3).map(renderTagChip).join('');
    const moreTags = licenseTags.length > 3
        ? '<span class="license-tag-chip license-tag-more" title="'+escapeHtml(licenseTags.slice(3).map((tag) => tag.name).join(', '))+'">+'+(licenseTags.length - 3)+'</span>'
        : '';
    const emptyState = licenseTags.length === 0 ? '<span class="license-tag-empty">Sin etiquetas</span>' : '';
    const editButton = license.deleted_at
        ? ''
        : '<button type="button" class="license-tag-assignment-open" data-license-id="'+escapeHtml(license.id)+'" title="Editar etiquetas" aria-label="Editar etiquetas de '+escapeHtml(license.name || 'la licencia')+'"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>';

    return '<td class="columns-tags text-start"><div class="license-tags-cell">'+visibleTags+moreTags+emptyState+editButton+'</div></td>';
}

function renderAssignmentOptions(selectedTagIds){
    const selected = new Set(selectedTagIds.map(String));
    const content = licenseState.licenseTags.map((tag) => {
        return '<label class="license-tag-assignment-option"><input class="form-check-input license-tag-assignment-checkbox" type="checkbox" value="'+escapeHtml(tag.id)+'"'+(selected.has(String(tag.id)) ? ' checked' : '')+'><span>'+renderTagChip(tag)+'</span></label>';
    }).join('');
    $('#license-tag-assignment-options').html(content || '<p class="license-tag-empty-state">No hay etiquetas disponibles. Puedes crear una desde el filtro de etiquetas.</p>');
}

function showTagModal(selector){
    const modal = $(selector);
    if(modal.parent()[0] !== document.body) modal.appendTo('body');
    modal.modal('show');
}

export function openLicenseTagAssignment(licenseId){
    const license = licenseState.licenses.find((item) => String(item.id) === String(licenseId));
    if(!license || license.deleted_at){
        alertWarning('No se puede editar las etiquetas de esta licencia.');
        return;
    }

    licenseState.activeTagLicenseId = license.id;
    $('#license-tag-assignment-license-name').text(license.name || 'Licencia sin nombre');
    renderAssignmentOptions((license.tags || []).map((tag) => tag.id));
    $('#license-tag-assignment-save').prop('disabled', false);
    showTagModal('#license-tag-assignment-modal');
}

export function saveLicenseTagAssignment(onSaved){
    if(licenseState.activeTagLicenseId === null){
        alertWarning('Selecciona una licencia antes de guardar sus etiquetas.');
        return;
    }

    const button = $('#license-tag-assignment-save');
    const tagIds = $('.license-tag-assignment-checkbox:checked').map(function(){ return String($(this).val()); }).get();
    button.prop('disabled', true);
    PostMethodFunction('/admin/licenses/tags/sync-license', {
        license_id: licenseState.activeTagLicenseId,
        tag_ids: JSON.stringify(tagIds),
    }, null, function(){
        button.prop('disabled', false);
        licenseState.activeTagLicenseId = null;
        $('#license-tag-assignment-modal').modal('hide');
        alertSuccess('Etiquetas actualizadas');
        if(onSaved) onSaved();
    }, function(){
        button.prop('disabled', false);
    });
}

export function openTagManager(){
    $('#license-tag-filter-toggle').dropdown('hide');
    renderTagManagerList();
    showTagModal('#license-tag-manager-modal');
}

export function createTag(onUpdated){
    const input = $('#license-tag-new-name');
    const name = String(input.val() || '').trim();
    if(!name){
        alertWarning('Escribe el nombre de la etiqueta.');
        input.trigger('focus');
        return;
    }

    const button = $('#license-tag-create');
    button.prop('disabled', true);
    PostMethodFunction('/admin/licenses/tags/add', {name}, null, function(){
        button.prop('disabled', false);
        input.val('');
        alertSuccess('Etiqueta creada');
        refreshLicenseTags(onUpdated);
    }, function(){
        button.prop('disabled', false);
    });
}

export function updateTag(button, onUpdated){
    const row = $(button).closest('.license-tag-manager-row');
    const tagId = row.attr('data-tag-id');
    const name = String(row.find('.license-tag-management-name').val() || '').trim();
    if(!name){
        alertWarning('Escribe el nombre de la etiqueta.');
        row.find('.license-tag-management-name').trigger('focus');
        return;
    }

    $(button).prop('disabled', true);
    PostMethodFunction('/admin/licenses/tags/update', {id: tagId, name}, null, function(){
        $(button).prop('disabled', false);
        alertSuccess('Etiqueta actualizada');
        refreshLicenseTags(onUpdated);
    }, function(){
        $(button).prop('disabled', false);
    });
}

export function deleteTag(button, onUpdated){
    const row = $(button).closest('.license-tag-manager-row');
    const tagId = row.attr('data-tag-id');
    const tag = licenseState.licenseTags.find((item) => String(item.id) === String(tagId));
    if(!tag) return;

    swallMessage(
        'Eliminar etiqueta',
        'Se quitará «'+escapeHtml(tag.name)+'» de las licencias asociadas. ¿Continuar?',
        'warning',
        'Sí, eliminar',
        'Cancelar',
        null,
        function(){
            PostMethodFunction('/admin/licenses/tags/delete', {id: tagId}, null, function(){
                alertSuccess('Etiqueta eliminada');
                refreshLicenseTags(onUpdated);
            }, null);
        },
        null
    );
}
