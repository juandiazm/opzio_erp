<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Session;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use App\Models\income;

use App\traits\incomes_trait;
class incomes_controller extends Controller
{
    use incomes_trait;
    //Add Income
    public function create_income(Request $request){
        $Response = $this->Income_Createincome(
            $request->state,
            $request->client_id,
            $request->client_identification,
            $request->client_name,
            $request->timely_payment,
            $request->cutoff_date,
            $request->description,
            $request->licenses,
            quotation_totalize: $request->boolean('quotation_totalize', true),
            description_html: $request->input('description_html')
        );
        if($Response['status'] == 1){
            $billingSync = app(\App\Services\LicenseBillingCycleService::class)
                ->syncPaidIncome((int) $request->income_id);
            if ($billingSync['status'] != 1) {
                \Illuminate\Support\Facades\Log::error('Manual income payment could not synchronize license billing dates.', [
                    'income_id' => (int) $request->income_id,
                    'message' => $billingSync['message'],
                ]);
                $Response['billing_cycle_sync'] = [
                    'status' => 0,
                    'message' => $billingSync['message'],
                ];
            }

            return $Response;
        }
        return \Response::json($Response , 400);
    }

    public function importMassiveQuotations(Request $request)
    {
        $Response = $this->Income_CreateMassive(
            $request,
        );

        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }

    public function download_template(Request $request){
        return Storage::disk('incomes')->download('income_template.xlsx');
    }

    public function show_pdf(string $filename){
        $filename = basename($filename);
        if (!preg_match('/^[A-Za-z0-9-]+\.pdf$/', $filename)) {
            abort(404);
        }

        $disk = Storage::disk('incomes_pdfs');
        if (!$disk->exists($filename)) {
            abort(404);
        }

        return response()->file($disk->path($filename), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    //Get incomes page
    public function get_page(Request $request){
        $validatedFilters = $request->validate([
            'states' => ['sometimes', 'array'],
            'states.*' => ['integer', 'in:0,1,2,3,4'],
        ]);
        $Response = $this->Income_GetPage(
            $request->pagination,
            $request->search,
            $request->state,
            true,
            $request->input('due_status', 'all'),
            $request->input('sort_by', 'created_at'),
            $request->input('sort_direction', 'desc'),
            $validatedFilters['states'] ?? null
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Get income page by client id
    public function get_page_by_client_id(Request $request){
        $Response = $this->Income_GetPageByClientId(
            Session::get('client_user')['active_client']['id'],
            $request->pagination,
            $request->search,
            $request->state,
            true
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Get income licenses
    public function get_licenses(Request $request){
        $Response = $this->Income_GetIncomeLicenses(
            $request->income_id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Update Income
    public function update_income(Request $request){
        $Response = $this->Income_UpdateIncome(
            $request->id,
            $request->state,
            $request->client_id,
            $request->client_identification,
            $request->client_name,
            $request->timely_payment,
            $request->cutoff_date,
            $request->description,
            $request->bill_name,
            $request->bill_final_value,
            $request->licenses,
            $request->has('quotation_totalize') ? $request->boolean('quotation_totalize') : null,
            $request->input('description_html'),
            $request->boolean('notify_client'),
            (int) $request->state === 3
                ? 'Pago manual realizado por el administrador '.(Session::get('user')['email'] ?? '')
                : null
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Change income state
    public function change_state(Request $request){
        $Response = $this->Income_UpdateIncomeState(
            $request->income_id,
            $request->state
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Change income state to paid
    public function change_state_to_pay(Request $request){
        $Response = $this->Income_UpdateIncomePaymentData(
            $request->income_id
            ,1
            ,Carbon::now()
            ,'Pago manual realizado por el administrador '.Session::get('user')['email']
            ,$request->bill_name
            ,$request->bill_final_value
            ,filter_var($request->notify_client, FILTER_VALIDATE_BOOLEAN)
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Send income
    public function send_income(Request $request){
        $Response = $this->Income_SendIncome(
            $request->income_id
            ,$request->receivers
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function get_payment_reminder_recipients(Request $request){
        $Response = $this->Income_GetPaymentReminderRecipients(
            $request->income_id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function send_payment_reminder(Request $request){
        $Response = $this->Income_SendPaymentReminder(
            $request->income_id,
            $request->phone,
            $request->input('channel', 'sms')
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Get income data for unlogged user
    public function get_income_data_for_payment_unlogged(Request $request){
        $Response = $this->Income_GetIncomeDataForPaymentUnlogged(
            $request->unique_id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function get_incomes_by_state_date_range_report(Request $request){
        $Response = $this->Income_GetIncomesByStateDateRangeReport(
            $request->fromDate
            ,$request->toDate
            ,$request->states
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function get_incomes_payed_by_date_range_report(Request $request){
        $Response = $this->Income_GetIncomesPayedByDateRangeReport(
            $request->fromDate
            ,$request->toDate
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }

    public function create_siigo_invoice(Request $request) {
        $income = income::find($request->income_id);
        if ($income == null) {
            return \Response::json([
                'status' => 0,
                'message' => 'Income not found'
            ], 400);
        }

        $Response = $this->Income_CreateSiigoInvoice($income);
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
}
