import { incomeState } from './state.js';
import * as list from './list.js';
import * as create from './create.js';
import * as update from './update.js';
import * as order from './order.js';
import * as preview from './preview.js';
import * as incomeImport from './import.js';
import * as advances from './advances.js';
import * as goals from './goals.js';
import * as paymentReminder from './payment-reminder.js';
import { goToIncomesTraceability } from './shared.js';
import { initRichTextEditors, initializeRichTextEvents } from './rich-text.js';
import { getUpdateRecordId, setUpdateRecordId } from '../layouts/record-url.js';

function changeTab(event){
    const selectedTab = event && event.target
        ? $(event.target).closest('#nav-tab .nav-link')
        : $('#nav-tab .nav-link.active').first();
    if(!selectedTab.length) return;
    incomeState.currentTab = selectedTab.attr('id');
    incomeState.currentContainer = $(selectedTab.attr('data-bs-target'));
    incomeState.currentLicencesList = [];
    if(incomeState.currentTab != 'nav-update-tab') $('#nav-update-tab').addClass('d-none');
    if(incomeState.tabsView[incomeState.currentTab] == false && incomeState.currentTab == 'nav-list-tab'){
        $('#search-list-input').focus();
        list.getIncomesPage();
    }else if(incomeState.tabsView[incomeState.currentTab] == false && incomeState.currentTab == 'nav-create-tab'){
        create.getAllClients();
    }else if(incomeState.tabsView[incomeState.currentTab] == false && incomeState.currentTab == 'nav-goals-tab'){
        goals.getGoals();
    }else if(incomeState.currentTab == 'nav-update-tab'){
        $('#nav-update-tab').removeClass('d-none');
        if(incomeState.currentIncome){
            setUpdateRecordId(incomeState.currentIncome.unique_id || incomeState.currentIncome.id);
            create.getAllClients(update.showCurrentIncome);
        }else if(incomeState.incomeId){
            list.getIncomesPage();
        }
    }
    incomeState.tabsView[incomeState.currentTab] = true;
}

$(document).on('click', '#nav-tab .nav-link', changeTab);
$(document).on('change', '#db-pagination-per-page', list.changePageSize);
$(document).on('click', '.income-sort-button', function(){ list.toggleIncomeSort($(this).attr('data-sort-by')); });
$(document).on('change', '#income-mobile-sort-field', function(){
    const sortBy = $(this).val();
    if(sortBy !== incomeState.sortBy) list.toggleIncomeSort(sortBy);
});
$(document).on('click', '#income-mobile-sort-direction', function(){ list.toggleIncomeSort(incomeState.sortBy); });
$(document).on('click', '#income-state-filter-select-all', function(){
    $('.income-state-filter').prop('checked', true);
    list.updateStateFilterSummary();
    incomeState.pagination.page = 1;
    list.getIncomesPage();
});
$(document).on('click', '#db-pagination .page-item-number', list.changePage);
$(document).on('click', '#db-page-item-back', list.selectBackPage);
$(document).on('click', '#db-page-item-next', list.selectNextPage);
$(document).on('click', '.list-update-btn', function(){ list.goToUpdateTab(this); });
$(document).on('change', '#search-list-input', function(){ incomeState.pagination.page = 1; list.getIncomesPage(); });
$(document).on('change', '.income-state-filter', function(){
    const stateOptions = $('.income-state-filter');
    if(stateOptions.filter(':checked').length === 0) stateOptions.prop('checked', true);
    list.updateStateFilterSummary();
    incomeState.pagination.page = 1;
    list.getIncomesPage();
});
$(document).on('change', '#due-status-list-input', function(){ incomeState.pagination.page = 1; list.getIncomesPage(); });
$(document).on('click', '.list-delete-btn', function(){ list.deleteIncome($(this).parent().parent().attr('income-id')); });
$(document).on('click', '.list-view-order', function(){ if(list.setCurrentIncomeFromRow(this)) order.showIncomeOrder(); });
$(document).on('click', '.list-update-traceability', function(){ if(list.setCurrentIncomeFromRow(this)) goToIncomesTraceability('id%'+incomeState.currentIncome.id); });

$(document).on('change', '.input-client', create.loadClientData);
$(document).on('click', '.state-input', create.changeCreateOrderState);
$(document).on('change', '.input-item-license', create.loadLicenseData);
$(document).on('change', '.input-item-comission', create.getComissionValue);
$(document).on('click', '.add-license-button', create.addLicenseItem);
$(document).on('click', '.delete-license-button', create.deleteLicenseItem);
$(document).on('click', '.update-license-button', create.updateLicenseItem);
$(document).on('change', '.input-timely-payment', create.changeTimelyPayment);
$(document).on('input change', '#create-income-container, #update-income-container', preview.refreshIncomePreview);
$(document).on('click', '#create-income-container .state-input, #update-income-container .state-input', preview.refreshIncomePreview);
$(document).on('click', '#create-income-button', create.createIncome);
$(document).on('click', '#update-income-button', update.updateIncome);
$(document).on('click', '#toggle-income-header', update.toggleIncomeHeader);
$(document).on('click', '#view-income-document', order.showIncomeOrder);
$(document).on('click', '#print-income-button', order.printPdf);

$(document).on('click', '#close-order-viewer, [data-close-order-viewer]', order.closeOrderViewer);
    preview.refreshIncomePreview();
$(document).on('click', '#order-viewer-container', function(event){ if(event.target === this) order.closeOrderViewer(); });
$(document).on('click', '#pdf-prev-page', order.pdfPrevPage);
$(document).on('click', '#pdf-next-page', order.pdfNextPage);
$(document).on('click', '#pdf-zoom-in', order.pdfZoomIn);
$(document).on('click', '#pdf-zoom-out', order.pdfZoomOut);
$(document).on('click', '#pdf-print', order.printPdf);
$(document).on('click', '#pdf-download', order.downloadPdf);
$(document).on('click', '#pdf-share', order.shareIncomePdf);
$(document).on('click', '#pdf-fullscreen', order.fullscreenPdf);
$(document).on('click', '#send-order-button', order.sendOrder);
$(document).on('click', '#cancel-send-order-button', order.cancelSendOrder);
$(document).on('click', '#confirm-send-order-button', order.confirmSendOrder);
$(document).on('click', '.receiver-item-delete', order.deleteReceiver);
$(document).on('click', '.receiver-item-create', order.createReceiver);

$(document).on('click', '#import-report-excel-container', incomeImport.getImportAssistantsExcel);
$(document).on('change', '#import-report-excel-input', incomeImport.importAssistantsExcel);
$(document).on('click', '#import-report-excel-input', function(event){ event.stopPropagation(); });

$(document).on('click', '.list-manage-advances', advances.openAdvancesModal);
$(document).on('click', '.list-payment-reminder', paymentReminder.openPaymentReminder);
$(document).on('click', '#income-payment-reminder-close, #income-payment-reminder-cancel', paymentReminder.closePaymentReminder);
$(document).on('click', '#income-payment-reminder-send', paymentReminder.sendPaymentReminder);
$(document).on('change', '#income-payment-reminder-phone', paymentReminder.syncRecipientChannel);
$(document).on('change', '#income-payment-reminder-channel', paymentReminder.syncRecipientChannel);
$(document).on('click', '#income-payment-reminder-modal', function(event){ if(event.target === this) paymentReminder.closePaymentReminder(); });
$(document).on('click', '#close-advances-modal', advances.closeAdvancesModal);
$(document).on('click', '#create-advance-button', advances.showCreateAdvanceForm);
$(document).on('click', '#cancel-advance-button', advances.hideAdvanceForm);
$(document).on('click', '#save-advance-button', advances.saveAdvance);
$(document).on('click', '.advance-item-edit', advances.editAdvance);
$(document).on('click', '.advance-item-delete', advances.deleteAdvance);

$(document).on('click', '#income-goal-toggle', goals.toggleForm);
$(document).on('click', '#income-goal-save', goals.saveGoal);
$(document).on('click', '#income-goal-cancel', goals.cancelGoal);
$(document).on('click', '.income-goal-update', goals.editGoal);
$(document).on('click', '.income-goal-delete', goals.deleteGoal);
$(document).on('click', '.income-goal-restore', goals.restoreGoal);

window.createSiigoInvoice = list.createSiigoInvoice;

$(document).ready(function(){
    incomeState.incomeId = getUpdateRecordId(['income_uid']);
    if(incomeState.incomeId != null && incomeState.incomeId != '' && incomeState.incomeId != 0) setUpdateRecordId(incomeState.incomeId, ['income_uid']);
    order.init();
    initializeRichTextEvents();
    initRichTextEditors(document);
    goals.initializeGoalForm();
    changeTab();
});