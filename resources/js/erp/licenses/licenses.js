import { licenseState } from './state.js';
import { getClients, getEmployees, verificationInputChange } from './shared.js';
import * as list from './list.js';
import * as tags from './tags.js';
import { addLicense } from './create.js';
import * as update from './update.js';
import { licenseTypeChange } from './details.js';
import { addLicenseDocument, updateLicenseDocument, deleteLicenseDocument } from './documents.js';
import { addnotification, changeNotificationPosition, updateNotification, deleteNotification, restoreNotification, forceDeleteNotification, syncContactType, openLicenseContactTags, unlinkLicenseContactTag } from './notifications.js';
import { getUpdateRecordId, setUpdateRecordId } from '../layouts/record-url.js';

function showCurrentLicense(){
    update.showCurrentLicense();
}

function openCurrentLicense(){
    showCurrentLicense();
}

function loadLicenseFromUrl(){
    if(licenseState.urlLicenseId == null || licenseState.currentLicense != null) return false;
    const licenseId = licenseState.urlLicenseId;
    licenseState.urlLicenseId = null;
    list.getLicenseById(licenseId, openCurrentLicense);
    return true;
}

function changeTab(){
    licenseState.currentTab = $('#nav-tab .active').attr('id');
    if(licenseState.currentTab!='nav-update-tab') $('#nav-update-tab').addClass('d-none');
    if(licenseState.tabsView[licenseState.currentTab]==false && licenseState.currentTab == 'nav-list-tab'){
        $('#search-list-input').focus();
        if(!loadLicenseFromUrl()) tags.getLicenseTags(list.getLicensesPage);
        else tags.getLicenseTags();
    }else if(licenseState.tabsView[licenseState.currentTab]==false && licenseState.currentTab == 'nav-create-tab'){
    }else if(licenseState.tabsView[licenseState.currentTab]==false && licenseState.currentTab == 'nav-traceability-tab'){
    }else if(licenseState.currentTab == 'nav-update-tab'){
        $('#nav-update-tab').removeClass('d-none');
        if(licenseState.currentLicense){
            setUpdateRecordId(licenseState.currentLicense.id);
        }else{
            loadLicenseFromUrl();
        }
    }
    licenseState.tabsView[licenseState.currentTab] = true;
}

function goToLicensesTraceability(search){
    $('#nav-traceability').attr('search',search);
    $('#nav-traceability-tab').tab('show');
    $('#nav-traceability-tab').trigger('click');
}

$(document).on('click', '#nav-tab .nav-link', changeTab);
$(document).on('click', '.verification-input-icon', verificationInputChange);
$(document).on('click', '#add-license-button', function(){addLicense(showCurrentLicense);});
$(document).on('change', '#db-pagination-per-page', list.DBchangePageSize);
$(document).on('click', '#db-pagination .page-item-number', list.DBchangePage);
$(document).on('click', '#db-page-item-back', list.DBselectBackPage);
$(document).on('click', '#db-page-item-next', list.DBselectNextPage);
$(document).on('click', '.list-update-btn', function(){list.goToUpdateTab(this, openCurrentLicense);});
$(document).on('click', '.list-delete-btn', function(){update.deleteLicense($(this).parent().parent().attr('license-id'), list.getLicensesPage);});
$(document).on('change', '#search-list-input', function(){
    licenseState.dbPagination.page = 1;
    list.getLicensesPage();
});
$(document).on('change', '#state-list-input', function(){
    licenseState.dbPagination.page = 1;
    list.getLicensesPage();
});
$(document).on('change', '.license-tag-filter', function(){
    tags.updateTagFilterFromInputs();
    licenseState.dbPagination.page = 1;
    list.getLicensesPage();
});
$(document).on('click', '#license-tag-filter-select-all', function(){
    tags.selectAllTagFilters();
    licenseState.dbPagination.page = 1;
    list.getLicensesPage();
});
$(document).on('click', '#license-tag-manager-open', function(){ tags.openTagManager(); });
$(document).on('click', '#license-tag-create', function(){ tags.createTag(list.getLicensesPage); });
$(document).on('click', '.license-tag-management-update', function(){ tags.updateTag(this, list.getLicensesPage); });
$(document).on('click', '.license-tag-management-delete', function(){ tags.deleteTag(this, list.getLicensesPage); });
$(document).on('click', '.license-tag-assignment-open', function(){ tags.openLicenseTagAssignment($(this).attr('data-license-id')); });
$(document).on('click', '#license-tag-assignment-save', function(){ tags.saveLicenseTagAssignment(list.getLicensesPage); });
$(document).on('click', '.list-update-traceability', function(){
    let currentLicense = list.setCurrentLicenseFromRow(this);
    if(currentLicense != null){
        goToLicensesTraceability('id%'+currentLicense.id);
    }
});
$(document).on('click', '#update-license-button', update.updateLicense);
$(document).on('click', '#update-license-delete', function(){update.deleteLicense(licenseState.currentLicense.id, list.getLicensesPage);});
$(document).on('click', '#update-license-restore', update.restoreLicense);
$(document).on('change', '#update-license-type', licenseTypeChange);
$(document).on('click', '#update-license-go-traceability', function(){
    goToLicensesTraceability('id%'+licenseState.currentLicense.id);
});
$(document).on('click','#add-license-documens-button', addLicenseDocument);
$(document).on('click', '.update-license-file-btn', updateLicenseDocument);
$(document).on('click', '.delete-license-file-btn', deleteLicenseDocument);
$(document).on('click', '#add-notification', addnotification);
$(document).on('click', '.notification-position-up-buttons', function(){changeNotificationPosition($(this),'up');});
$(document).on('click', '.notification-position-down-buttons', function(){changeNotificationPosition($(this),'down');});
$(document).on('click', '.update-notification-btn', updateNotification);
$(document).on('click', '.delete-notification-btn', deleteNotification);
$(document).on('click', '.restore-notification-btn', restoreNotification);
$(document).on('click', '.force-delete-notification-btn', forceDeleteNotification);
$(document).on('click', '.update-notification-row .contact-tag-add', openLicenseContactTags);
$(document).on('click', '.update-notification-row .contact-tag-remove', unlinkLicenseContactTag);
$(document).on('change', '.notification-type', syncContactType);

$(document).ready(function(){
    licenseState.urlLicenseId = getUpdateRecordId(['license_id']);
    if(licenseState.urlLicenseId != null) setUpdateRecordId(licenseState.urlLicenseId, ['license_id']);
    $.when(
        getClients(),
        getEmployees(),
    ).done(function(){
        changeTab();
    });
});