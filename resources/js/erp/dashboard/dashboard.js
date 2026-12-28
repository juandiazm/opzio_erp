import { dashboardState } from './state.js';
import * as indicators from './indicators.js';
import * as tables from './tables.js';
import * as charts from './charts.js';
import * as goals from './goals.js';
import * as recurrence from './recurrence.js';

function schedule(callback){
    if(dashboardState.timeout != null) clearTimeout(dashboardState.timeout);
    dashboardState.timeout = setTimeout(callback, 500);
}

$(document).on('change', '#income-outcome-month-input', function(){ schedule(indicators.getIncomeOutcomeValuesByMonth); });
$(document).on('change', '#income-goals-month', function(){ schedule(goals.getIncomeGoalsProgress); });
$(document).on('change', '.income-outcome-by-month-input', function(){ schedule(charts.getIncomesOutcomesByMonthRange); });
$(document).on('change', '.sales-by-month-input', function(){ schedule(charts.getIncomesOutcomesByMonthRange); });
$(document).on('click', '.due-clients-row', tables.goToLicense);
$(document).on('change', '.sales-by-month-input', function(){ schedule(charts.getSalesByMonthRange); });
$(document).on('change', '.incomes-by-client-input', function(){ schedule(charts.getIncomesByClientDateRange); });
$(document).on('change', '.incomes-by-license-tag-input', function(){ schedule(charts.getIncomesByLicenseTagDateRange); });
$(document).on('change', '.incomes-by-recurrence-input', function(){ schedule(recurrence.getIncomesByRecurrenceRange); });

$(document).ready(function(){
    goals.getIncomeGoalsProgress();
    recurrence.getIncomesByRecurrenceRange();
    indicators.getIncomeOutcomeValuesByMonth();
    indicators.getIncomesByStatus(2, tables.showCollectIncomes, ['.collect-container', '.approve-incomes-segment']);
    indicators.getIncomesByStatus(0, tables.showQuotationIncomes, ['.quotation-segment']);
    indicators.getActiveClientsAndLicenses();
    charts.getIncomesOutcomesByMonthRange();
    tables.getClientLicencesDues();
    charts.getNewClientsByDateRange();
    charts.getSalesByMonthRange();
    charts.getIncomesByClientDateRange();
    charts.getIncomesByLicenseTagDateRange();
});