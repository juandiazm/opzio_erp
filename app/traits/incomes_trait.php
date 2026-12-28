<?php
namespace App\traits;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\URL;
use Session;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\GenericImport;
use PhpOffice\PhpSpreadsheet\Shared\Date;

use App\Models\income;
use App\Models\income_advance;
use App\Models\income_payment;
use App\Models\income_license;
use App\Models\client;
use App\Models\license;
use App\Models\license_notification;
use App\Support\SanitizedHtml;

use Carbon\Carbon;


use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

trait incomes_trait
{
    use
        pdf_trait
        , clients_trait
        , mail_trait
        , open_ia_trait
        , twilio_sms_trait
        , whatsapp_notifications_trait
    ;
    //Add License
    public function Income_Createincome(
        $state,
        $client_id,
        $client_identification,
        $client_name,
        $timely_payment,
        $cutoff_date,
        $description,
        $licenses,
        $bill_name = null,
        $bill_final_value = null,
        $create_at = null,
        $quotation_totalize = true,
        $description_html = null
    ) {
        $Response = array(
            'status' => 0,
            'message' => 'Error',
            'data' => null
        );
        try {
            $dbLicenses = license::whereIn('id', collect($licenses)->pluck('license_id'))->get();
            $income = new income();
            $income->unique_id = strtoupper(strtoupper(Str::uuid()->toString()));
            $income->state = $state;
            $income->client_id = $client_id;
            $income->client_identification = $client_identification;
            $income->client_name = $client_name;
            $income->timely_payment = $timely_payment;
            $income->cutoff_date = $cutoff_date;
            $cleanDescriptionHtml = SanitizedHtml::clean($description_html);
            $income->description = SanitizedHtml::plainText($cleanDescriptionHtml !== '' ? $cleanDescriptionHtml : $description);
            $income->description_html = $cleanDescriptionHtml !== '' ? $cleanDescriptionHtml : null;
            $income->total = collect($licenses)->sum('total');
            $income->quotation_totalize = (int) $state === 0
                ? filter_var($quotation_totalize, FILTER_VALIDATE_BOOLEAN)
                : true;
            $income->bill_name = $bill_name;
            $income->bill_final_value = $bill_final_value;
            if ($create_at != null) {
                $income->created_at = $create_at;
            }
            $income->save();
            $licensesList = [];
            $timely_payment = Carbon::parse($timely_payment);
            foreach ($licenses as $item) {
                $dbLicense = $dbLicenses->where('id', $item['license_id'])->first();
                if ($dbLicense) {
                    $income_license = new income_license();
                    $income_license->income_id = $income->id;
                    $income_license->license_id = $item['license_id'];
                    $income_license->license_name = $item['license_name'];
                    $income_license->timely_payment = Carbon::parse($timely_payment);
                    $income_license->service_id = $item['service_id'];
                    $income_license->service_name = $item['service_name'];
                    $income_license->recurrence_months = $item['recurrence_months'];
                    $income_license->value = $item['value'];
                    $income_license->comission = $item['comission'];
                    $income_license->employee_id = $item['employee_id'];
                    $income_license->employee_name = $item['employee_name'];
                    $income_license->tax_id = $item['tax_id'];
                    $income_license->tax_name = $item['tax_name'];
                    $income_license->tax_value = ($item['tax_value'] == null || $item['tax_value'] == '') ? 0 : $item['tax_value'];
                    $itemDescriptionHtml = SanitizedHtml::clean($item['description_html'] ?? $item['description'] ?? '');
                    $income_license->description = SanitizedHtml::plainText($itemDescriptionHtml);
                    $income_license->description_html = $itemDescriptionHtml !== '' ? $itemDescriptionHtml : null;
                    $income_license->total = $item['total'];
                    $income_license->hours = $item['hours'];
                    $income_license->save();
                    $licensesList[] = $income_license;
                }
            }
            $url = url('/') . '/client/payments/pay/' . $income->unique_id;
            $income['licenses'] = $licensesList;
            $clientResponse = $this->Client_GetClientById($client_id);
            $pdfResponse = null;
            if ($clientResponse['status'] == 1) {
                if ($this->Income_UsesPurchaseOrderPdf($state)) {
                    QrCode::format('png')->size(500)->generate($url, Storage::disk('incomes_qr')->path($income->unique_id . '.png'));
                    $pdfResponse = $this->Income_CreateOrderPurchasePdf($income, $clientResponse['data']);
                } else {
                    $pdfResponse = $this->Income_CreateOrderQuotationPdf($income, $clientResponse['data']);
                }
            }
            $Response['status'] = 1;
            $Response['message'] = 'Income created';
            $Response['data'] = [
                'income' => $income,
                'pdfResponse' => $pdfResponse
            ];
        } catch (\Exception $e) {
            info('Income_Createincome error: ' . $e->getMessage());
            $Response['message'] = 'Income_Createincome: ' . $e->getMessage();
        }
        return $Response;
    }

    public function Income_CreateMassive($request)
    {
        $Response = [
            'status' => 0,
            'message' => 'Error',
            'data' => null
        ];
        $request->validate([
            'import_file_input' => 'required|file|mimes:xlsx,xls',
        ]);

        try {
            $import = new GenericImport();
            $rows = Excel::toCollection($import, $request->file('import_file_input'))[0]; // Primera hoja
            $rows = $rows->skip(1); // Omite encabezado

            $grouped = $rows->groupBy(function ($row): mixed {
                return $row[0];
            });
            $results = [];

            foreach ($grouped as $client_unique_id => $items) {
                $firstRow = $items->first();
                $timely_payment = Date::excelToDateTimeObject($firstRow[1]); // Columna B
                $timely_payment = Carbon::instance($timely_payment);
                $cutoff_date = Date::excelToDateTimeObject($firstRow[2]);// Columna C 
                $cutoff_date = Carbon::instance($cutoff_date);
                $client = client::where('unique_id', $client_unique_id)->first();
                if (!$client) {
                    \Log::warning("Cliente no encontrado: ID $client_unique_id");
                    continue;
                }

                $licenses = [];
                $license_ids = $items->pluck(3)->toArray(); // Columna D: licencia_id
                $dbLicenses = license::with(['service','service.tax'])->whereIn('unique_id', $license_ids)->get();

                foreach ($items as $row) {
                    $license_id = $row[3];
                    $value = (float) $row[4]; // Columna E
                    $hours = (int) $row[5];   // Columna F
                    $commission = (float) $row[6]; // Columna G
                    $desc = trim((string) $row[7]); // Columna H

                    $license = $dbLicenses->where('unique_id', $license_id)->first();
                    if (!$license) {
                        \Log::warning("Licencia no encontrada: ID $license_id");
                        continue;
                    }
                    $tax_id = null;
                    $tax_name = null;
                    $tax_value = null;
                    if ($license->service && $license->service->tax) {
                        $tax_name = $license->service->tax->name;
                        $tax_value = $license->service->tax->value;
                    }

                    $licenses[] = [
                        'license_id' => $license->id,
                        'license_name' => $license->name,
                        'service_id' => $license->service_id,
                        'service_name' => optional($license->service)->name,
                        'recurrence_months' => $license->type==2?null:$license->recurrence_months,
                        'value' => $value,
                        'comission' => $commission,
                        'employee_id' => $license->employee_id,
                        'employee_name' => optional($license->employee)->name,
                        'tax_id' => $tax_id,
                        'tax_name' => $tax_name,
                        'tax_value' => $tax_value, // Valor por defecto del IVA
                        'description' => $desc ?: '',
                        'total' => $value + ($value * ($tax_value??0 / 100)),
                        'hours' => $hours,
                    ];
                }

                $response = $this->Income_Createincome(
                    0, // Estado de cotización
                    $client->id,
                    $client->identification,
                    $client->name,
                    $timely_payment,
                    $cutoff_date,
                    '',
                    $licenses
                );

                $results[] = $response;
            }

            $Response['status'] = 1;
            $Response['message'] = 'Incomes creados exitosamente';
            $Response['data'] = $results;

        } catch (\Exception $e) {
            \Log::error('Error al crear ingresos masivos: ' . $e->getMessage());
            $Response['message'] = 'Error al crear ingresos masivos: ' . $e->getMessage();
        }

        return $Response;
    }

    //Get incomes page
    public function Income_GetPage(
        $pagination
        ,
        $search
        ,
        $state = null
        ,
        $with_trashed = false
        ,
        $due_status = 'all'
        ,
        $sort_by = 'created_at'
        ,
        $sort_direction = 'desc'
        ,
        $states = null
    ) {
        try {
            $sortableColumns = [
                'client_name' => 'client_name',
                'cutoff_date' => 'cutoff_date',
                'aging' => 'cutoff_date',
                'total' => 'total',
                'bill_name' => 'bill_name',
                'payment_date' => 'payment_date',
                'created_at' => 'created_at',
                'state' => 'state',
            ];
            $sortBy = is_string($sort_by) && isset($sortableColumns[$sort_by])
                ? $sort_by
                : 'created_at';
            $sortColumn = $sortableColumns[$sortBy];
            $sortDirection = is_string($sort_direction) && strtolower($sort_direction) === 'asc'
                ? 'asc'
                : 'desc';

            $incomes = income::with('client');
            if ($sortBy === 'aging') {
                $paidDirection = $sortDirection === 'asc' ? 'ASC' : 'DESC';
                $incomes = $incomes->orderByRaw(
                    'CASE WHEN state = 3 OR payment_state = 1 THEN 1 ELSE 0 END ' . $paidDirection
                );
            }
            $incomes = $incomes
                ->orderBy($sortColumn, $sortDirection)
                ->orderBy('id', 'desc');
            if ($with_trashed) {
                $incomes = $incomes->withTrashed();
            }
            if (is_array($states)) {
                $validStates = [0, 1, 2, 3, 4];
                $selectedStates = [];
                foreach ($states as $selectedState) {
                    if (is_int($selectedState) && in_array($selectedState, $validStates, true)) {
                        $selectedStates[] = $selectedState;
                    } elseif (is_string($selectedState) && in_array($selectedState, ['0', '1', '2', '3', '4'], true)) {
                        $selectedStates[] = (int) $selectedState;
                    }
                }
                $selectedStates = array_values(array_unique($selectedStates));
                if ($selectedStates !== [] && count($selectedStates) < count($validStates)) {
                    $incomes = $incomes->whereIn('state', $selectedStates);
                }
            } elseif ($state != null && $state != '' && $state != '-1') {
                $incomes = $incomes->where('state', $state);
            }
            if ($due_status === 'overdue' || $due_status === 'due_soon') {
                $today = Carbon::today();
                $incomes = $incomes
                    ->whereIn('state', [2, 4])
                    ->where('payment_state', '!=', 1)
                    ->whereNull('deleted_at');

                if ($due_status === 'overdue') {
                    $incomes = $incomes->where('cutoff_date', '<', $today->toDateString());
                } else {
                    $incomes = $incomes->whereBetween('cutoff_date', [
                        $today->toDateString(),
                        $today->copy()->addDays(7)->toDateString(),
                    ]);
                }
            }
            if ($search != null && $search != '') {
                $incomes = $incomes->where(function ($query) use ($search) {
                    $query->where('unique_id', 'like', '%' . $search . '%')
                        ->orWhere('client_identification', 'like', '%' . $search . '%')
                        ->orWhere('client_name', 'like', '%' . $search . '%')
                        ->orWhere('total', 'like', '%' . $search . '%')
                        ->orWhere('bill_name', 'like', '%' . $search . '%')
                        ->orWhere('payment_reference', 'like', '%' . $search . '%')
                    ;
                });
            }
            $pagination['total'] = $incomes->count();
            $pagination['totalPages'] = ceil($pagination['total'] / $pagination['per_page']);
            $incomes = $incomes->skip((($pagination['page'] - 1) * $pagination['per_page']))->take($pagination['per_page'])->get();
            //assoc data
            foreach ($incomes as $item) {
                $item->bill = null;
            }
            return [
                'status' => 1,
                'message' => 'Ingresos obtenidos',
                'pagination' => $pagination,
                'data' => $incomes
            ];
        } catch (\Exception $e) {
            info('Income_GetPage error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    //Get income page by client id
    public function Income_GetPageByClientId(
        $client_id
        ,
        $pagination
        ,
        $search
        ,
        $state = null
        ,
        $with_trashed = false
    ) {
        try {
            $incomes = income::with('client')->where('client_id', $client_id)->orderBy('created_at', 'desc');
            if ($with_trashed) {
                $incomes = $incomes->withTrashed();
            }
            if ($state != null && $state != '')
                $incomes = $incomes->where('state', $state);
            if ($search != null && $search != '') {
                $incomes = $incomes->where('unique_id', 'like', '%' . $search . '%')
                    ->orWhere('client_identification', 'like', '%' . $search . '%')
                    ->orWhere('client_name', 'like', '%' . $search . '%')
                    ->orWhere('total', 'like', '%' . $search . '%')
                ;
            }
            $pagination['total'] = $incomes->count();
            $pagination['totalPages'] = ceil($pagination['total'] / $pagination['per_page']);
            $incomes = $incomes->skip((($pagination['page'] - 1) * $pagination['per_page']))->take($pagination['per_page'])->get();
            //assoc data
            foreach ($incomes as $item) {
                $item->bill = null;
            }
            return [
                'status' => 1,
                'message' => 'Ingresos obtenidos',
                'pagination' => $pagination,
                'data' => $incomes
            ];
        } catch (\Exception $e) {
            info('Income_GetPageByClientId error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    //Get income licenses
    public function Income_GetIncomeLicenses(
        $income_id
    ) {
        try {
            //Filter by current client
            if (Session::has('client_user')) {
                $client_id = Session::get('client_user')['active_client']['id'];
                $income = income::where('id', $income_id)->where('client_id', $client_id)->first();
                if ($income == null) {
                    return [
                        'status' => 0,
                        'message' => 'Income not found'
                    ];
                }
            }
            $income_licenses = income_license::where('income_id', $income_id)->get();
            return [
                'status' => 1,
                'message' => 'Income licenses obtained',
                'data' => $income_licenses
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomeLicenses error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    //Update Income
    public function Income_UpdateIncome(
        $id,
        $state,
        $client_id,
        $client_identification,
        $client_name,
        $timely_payment,
        $cutoff_date,
        $description,
        $bill_name,
        $bill_final_value,
        $licenses,
        $quotation_totalize = null,
        $description_html = null,
        $notify_client = false,
        $payment_reference = null
    ) {
        $Response = array(
            'status' => 0,
            'message' => 'Error',
            'data' => null
        );
        try {
            $income = income::find($id);
            if ($income == null) {
                $Response['message'] = 'Income not found';
                return $Response;
            }

            $last_state = (int) $income->state;
            $state = (int) $state;
            $paymentRetry = $last_state === 3
                && $state === 3
                && (int) $income->payment_state !== 1;
            if ($last_state === 4) {
                $Response['message'] = 'No se puede cambiar el estado de un ingreso facturado';
                $Response['status'] = 0;
                return $Response;
            }

            $storedLicenses = income_license::where('income_id', $id)->get();
            $income->state = $state;
            if ($last_state === 3 && $state !== 3) {
                $income->payment_state = 0;
                $income->payment_date = null;
            }
            $income->client_id = $client_id;
            $income->client_identification = $client_identification;
            $income->client_name = $client_name;
            $income->timely_payment = $timely_payment;
            $income->cutoff_date = $cutoff_date;
            $cleanDescriptionHtml = SanitizedHtml::clean($description_html);
            $income->description = SanitizedHtml::plainText($cleanDescriptionHtml !== '' ? $cleanDescriptionHtml : $description);
            $income->description_html = $cleanDescriptionHtml !== '' ? $cleanDescriptionHtml : null;
            $income->bill_name = $bill_name;
            $income->bill_final_value = $bill_final_value;
            $income->total = collect($licenses)->sum('total');
            if ((int) $state !== 0) {
                $income->quotation_totalize = true;
            } elseif ($quotation_totalize !== null) {
                $income->quotation_totalize = filter_var($quotation_totalize, FILTER_VALIDATE_BOOLEAN);
            }
            $stateChanged = $last_state !== $state;
            $pdfTypeChanged = $this->Income_UsesPurchaseOrderPdf($last_state)
                !== $this->Income_UsesPurchaseOrderPdf($state);
            $pdfDataChanged = $this->Income_PdfDataChanged(
                $income,
                $storedLicenses,
                $licenses,
                $this->Income_UsesPurchaseOrderPdf($state)
            );
            $shouldUpdatePdf = $pdfTypeChanged
                || $pdfDataChanged
                || (!$stateChanged && !$paymentRetry);

            $income->save();
            income_license::where('income_id', $id)->delete();
            $licensesList = [];
            foreach ($licenses as $item) {
                $income_license = new income_license();
                $income_license->income_id = $income->id;
                $income_license->license_id = $item['license_id'];
                $income_license->license_name = $item['license_name'];
                $income_license->timely_payment = $income->timely_payment;
                $income_license->service_id = $item['service_id'];
                $income_license->service_name = $item['service_name'];
                $income_license->recurrence_months = $item['recurrence_months'];
                $income_license->value = $item['value'];
                $income_license->comission = $item['comission'];
                $income_license->employee_id = $item['employee_id'];
                $income_license->employee_name = $item['employee_name'];
                $income_license->tax_id = $item['tax_id'];
                $income_license->tax_name = $item['tax_name'];
                $income_license->tax_value = ($item['tax_value'] == null || $item['tax_value'] == '') ? 0 : $item['tax_value'];
                $itemDescriptionHtml = SanitizedHtml::clean($item['description_html'] ?? $item['description'] ?? '');
                $income_license->description = SanitizedHtml::plainText($itemDescriptionHtml);
                $income_license->description_html = $itemDescriptionHtml !== '' ? $itemDescriptionHtml : null;
                $income_license->total = $item['total'];
                $income_license->hours = $item['hours'];
                $income_license->save();
                $licensesList[] = $income_license;
            }

            if ($state === 3 && ($last_state !== 3 || $paymentRetry)) {
                $paymentResponse = $this->Income_UpdateIncomePaymentData(
                    $income->id,
                    1,
                    Carbon::now(),
                    $payment_reference,
                    $bill_name,
                    $bill_final_value,
                    filter_var($notify_client, FILTER_VALIDATE_BOOLEAN)
                );
                if ($paymentResponse['status'] != 1) {
                    $Response['message'] = $paymentResponse['message'];
                    return $Response;
                }

                foreach ([
                    'payment_state',
                    'payment_date',
                    'payment_reference',
                    'bill_name',
                    'bill_final_value',
                    'siigo_invoice_id',
                    'siigo_document_id',
                    'siigo_invoice_url',
                ] as $field) {
                    $income->{$field} = $paymentResponse['data']->{$field};
                }
            }

            $income['licenses'] = $licensesList;
            if ($shouldUpdatePdf) {
                $url = url('/') . '/client/payments/pay/' . $income->unique_id;
                $client = $this->Client_GetClientById($client_id);
                if ($client['status'] == 1) {
                    if ($this->Income_UsesPurchaseOrderPdf($state)) {
                        QrCode::format('png')->size(500)->generate($url, Storage::disk('incomes_qr')->path($income->unique_id . '.png'));
                        $pdfResponse = $this->Income_CreateOrderPurchasePdf($income, $client['data']);
                    } else {
                        $pdfResponse = $this->Income_CreateOrderQuotationPdf($income, $client['data']);
                    }
                }
            }
            $Response['status'] = 1;
            $Response['message'] = 'Income updated';
            $Response['data'] = $income;
        } catch (\Exception $e) {
            info('Income_UpdateIncome error: ' . $e->getMessage());
            $Response['message'] = 'Income_UpdateIncome: ' . $e->getMessage();
        }
        return $Response;
    }

    private function Income_UsesPurchaseOrderPdf($state)
    {
        return in_array((int) $state, [2, 3, 4], true);
    }

    private function Income_PdfDataChanged($income, $storedLicenses, $updatedLicenses, $purchasePdf)
    {
        $original = $income->getRawOriginal();
        $updated = $income->getAttributes();
        $fields = ['client_id', 'total'];

        if ($purchasePdf) {
            $fields[] = 'timely_payment';
            $fields[] = 'cutoff_date';
        } else {
            $fields[] = 'quotation_totalize';
        }

        foreach ($fields as $field) {
            $originalValue = $original[$field] ?? null;
            $updatedValue = $updated[$field] ?? null;

            if ($field === 'client_id') {
                $originalValue = $originalValue === null || $originalValue === '' ? null : (int) $originalValue;
                $updatedValue = $updatedValue === null || $updatedValue === '' ? null : (int) $updatedValue;
            } elseif ($field === 'total') {
                $originalValue = $this->Income_NormalizePdfNumber($originalValue);
                $updatedValue = $this->Income_NormalizePdfNumber($updatedValue);
            } elseif ($field === 'quotation_totalize') {
                $originalValue = filter_var($originalValue, FILTER_VALIDATE_BOOLEAN);
                $updatedValue = filter_var($updatedValue, FILTER_VALIDATE_BOOLEAN);
            } else {
                $originalValue = (string) ($originalValue ?? '');
                $updatedValue = (string) ($updatedValue ?? '');
            }

            if ($originalValue !== $updatedValue) {
                return true;
            }
        }

        $originalDescription = SanitizedHtml::clean(
            $original['description_html'] ?? $original['description'] ?? ''
        );
        $updatedDescription = SanitizedHtml::clean(
            $updated['description_html'] ?? $updated['description'] ?? ''
        );
        if ($originalDescription !== $updatedDescription) {
            return true;
        }

        return $this->Income_NormalizePdfLicenses($storedLicenses)
            !== $this->Income_NormalizePdfLicenses($updatedLicenses);
    }

    private function Income_NormalizePdfLicenses($licenses)
    {
        $normalized = [];
        foreach ($licenses as $license) {
            $data = is_array($license) ? $license : $license->toArray();
            $normalized[] = [
                'license_name' => (string) ($data['license_name'] ?? ''),
                'service_name' => (string) ($data['service_name'] ?? ''),
                'recurrence_months' => $this->Income_NormalizePdfNumber($data['recurrence_months'] ?? null),
                'description' => SanitizedHtml::clean(
                    $data['description_html'] ?? $data['description'] ?? ''
                ),
                'tax_value' => $this->Income_NormalizePdfNumber($data['tax_value'] ?? null),
                'tax_name' => (string) ($data['tax_name'] ?? ''),
                'hours' => $this->Income_NormalizePdfNumber($data['hours'] ?? null),
                'value' => $this->Income_NormalizePdfNumber($data['value'] ?? null),
                'total' => $this->Income_NormalizePdfNumber($data['total'] ?? null),
            ];
        }

        usort($normalized, function ($left, $right) {
            return strcmp(serialize($left), serialize($right));
        });

        return $normalized;
    }

    private function Income_NormalizePdfNumber($value)
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $number = trim((string) $value);
        if (!is_numeric($number)) {
            return $number;
        }

        $isNegative = substr($number, 0, 1) === '-';
        $number = ltrim($number, '+-');
        $parts = explode('.', $number, 2);
        $integer = ltrim($parts[0], '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = isset($parts[1]) ? rtrim($parts[1], '0') : '';
        $normalized = $integer . ($fraction === '' ? '' : '.' . $fraction);

        if ($normalized === '0') {
            $isNegative = false;
        }

        return ($isNegative ? '-' : '') . $normalized;
    }

    //Create order purchase pdf
    public function Income_CreateOrderPurchasePdf($income, $client)
    {
        $Response = array(
            'status' => 0,
            'message' => '',
            'data' => null
        );
        /*sort licenses by service name and license name*/
        $income->licenses = collect($income->licenses)->sortBy(function ($item) {
            return $item['service_name'] . $item['license_name'];
        })->values();
        $Data = [
            'income' => $income,
            'client' => $client,
            'public_path' => public_path() . '/',
            'storage_path' => storage_path('app/public') . '/'
        ];
        try {
            $pdf = $this->PDF_GenerarPDF('pdf.purchase_order', $Data);
            Storage::disk('incomes_pdfs')->put($income->unique_id . '.pdf', $pdf);
            $Response['status'] = 1;
            $Response['message'] = 'Order purchase pdf created';
        } catch (\Exception $e) {
            info('Income_CreateOrderPurchasePdf error: ' . $e->getMessage());
            $Response['message'] = 'Income_CreateOrderPurchasePdf: ' . $e->getMessage();
        }
        $Response['data'] = $Data;
        return $Response;
    }
    //Create order quotation pdf
    public function Income_CreateOrderQuotationPdf($income, $client)
    {
        $Response = array(
            'status' => 0,
            'message' => '',
            'data' => null
        );
        /*sort licenses by service name and license name*/
        $income->licenses = collect($income->licenses)->sortBy(function ($item) {
            return $item['service_name'] . $item['license_name'];
        })->values();
        $Data = [
            'income' => $income->toArray(),
            'client' => $client->toArray(),
            'public_path' => public_path() . '/',
            'storage_path' => storage_path('app/public') . '/'
        ];
        try {
            $pdf = $this->PDF_GenerarPDF('pdf.quotation_order', $Data);
            Storage::disk('incomes_pdfs')->put($income->unique_id . '.pdf', $pdf);
            $Response['status'] = 1;
            $Response['message'] = 'Order quotation pdf created';
        } catch (\Exception $e) {
            info('Income_CreateOrderQuotationPdf error: ' . $e->getMessage());
            $Response['message'] = 'Income_CreateOrderQuotationPdf: ' . $e->getMessage();
        }
        $Response['data'] = $Data;
        return $Response;
    }
    private function Income_PaymentReminderAvailable($income): bool
    {
        return $income && (int) $income->payment_state !== 1 && (int) $income->state !== 1;
    }

    private function Income_PaymentReminderCompanyContainsName(?string $recipientName, ?string $companyName): bool
    {
        $normalize = function (?string $value): string {
            $value = mb_strtolower(trim((string) $value), 'UTF-8');
            $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '';
            return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        };

        $recipient = $normalize($recipientName);
        $company = $normalize($companyName);
        if ($recipient === '' || $company === '') {
            return false;
        }

        return $recipient !== '' && $company !== '' && str_contains($company, $recipient);
    }

    protected function Income_PaymentReminderTemplateVariables($income, $recipientName = null, $totalAmount = null, $companyName = null): array
    {
        $value = function (string $key, $default = '') use ($income) {
            if (is_array($income)) {
                return $income[$key] ?? $default;
            }

            return data_get($income, $key, $default);
        };
        $total = $totalAmount ?? $value('total', 0);
        $cutoffDate = $value('cutoff_date');
        $uniqueId = trim((string) $value('unique_id'));
        $variableOne = trim((string) ($recipientName ?: $value('client_name')));
        $companyName = trim((string) ($companyName ?: data_get($income, 'client.name') ?: $value('client_name')));
        $variableTwo = $this->Income_PaymentReminderCompanyContainsName($variableOne, $companyName)
            ? substr($uniqueId, -5)
            : $companyName;

        return [
            '1' => $variableOne,
            '2' => $variableTwo,
            '3' => number_format($total, 0, ',', '.'),
            '4' => $cutoffDate ? Carbon::parse($cutoffDate)->format('Y-m-d') : '',
            '5' => (string) ((int) $value('days_overdue', 0)),
            '6' => trim((string) $value('unique_id')),
        ];
    }

    private function Income_PaymentReminderMessage($income, $clientName = null): string
    {
        $clientName = trim((string) ($clientName ?: $income->client_name));
        $documentType = (int) $income->state === 2 ? 'Orden de compra' : 'Cotización';
        $orderId = substr((string) $income->unique_id, -10);

        return 'Hola '.$clientName.', generamos la '.$documentType.' #'.$orderId.' por un valor de COP $'.number_format($income->total, 0, ',', '.').'. Paga antes del '.$income->cutoff_date.' en '.$income->payment_link;
    }

    private function Income_NormalizePaymentReminderPhone($phone): string
    {
        $phone = $this->TwilioSMS_NormalizePhone($phone);
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '' || strlen($digits) < 7 || strlen($digits) > 15) {
            throw new \InvalidArgumentException('El numero de destino no es valido.');
        }

        return $phone;
    }

    private function Income_PaymentReminderRecipientName($incomeId, string $phone, string $fallback): string
    {
        $recipients = $this->Income_GetPaymentReminderRecipients($incomeId);
        if (($recipients['status'] ?? 0) !== 1) {
            return $fallback;
        }

        $phoneKey = preg_replace('/\D+/', '', $phone);
        foreach ($recipients['recipients'] ?? [] as $recipient) {
            $recipientPhoneKey = preg_replace('/\D+/', '', (string) ($recipient['phone'] ?? ''));
            if ($recipientPhoneKey !== $phoneKey) {
                continue;
            }

            $recipientName = trim((string) ($recipient['name'] ?? ''));
            return $recipientName !== '' ? $recipientName : $fallback;
        }

        return $fallback;
    }

    public function Income_GetPaymentReminderRecipients($incomeId): array
    {
        try {
            $income = income::with('client')->find($incomeId);
            if (!$income) {
                return ['status' => 0, 'message' => 'El ingreso no existe.'];
            }
            if (!$this->Income_PaymentReminderAvailable($income)) {
                return ['status' => 0, 'message' => 'Este ingreso no tiene un link de pago disponible.'];
            }

            $client = $income->client;
            if (!$client || (int) $client->active !== 1) {
                return ['status' => 0, 'message' => 'El cliente no esta activo.'];
            }
            $fallbackName = trim((string) ($client->complete_name ?: $client->name ?: $income->client_name));

            $licenseIds = income_license::where('income_id', $income->id)->pluck('license_id')->filter()->values();
            $tagSlug = config('notifications.collection_tag', 'cobranza');
            $contacts = collect();
            $source = 'license';

            if ($licenseIds->isNotEmpty()) {
                $query = license_notification::query()
                    ->whereIn('license_id', $licenseIds)
                    ->where('active', 1);
                if (Schema::hasTable('notification_tags') && Schema::hasColumn('license_notifications', 'client_id')) {
                    $query->whereHas('tags', function ($tagQuery) use ($tagSlug) {
                        $tagQuery->where('slug', $tagSlug);
                    })->with('tags');
                }
                $contacts = $query->orderBy('position')->orderBy('id')->get();
            }

            $hasUsablePhone = function ($contact): bool {
                $phone = is_array($contact) ? ($contact['phone'] ?? null) : $contact->phone;
                if (trim((string) $phone) === '') {
                    return false;
                }
                $channels = is_array($contact) ? ($contact['channels'] ?? []) : ($contact->channels ?: []);
                if (is_string($channels)) {
                    $channels = json_decode($channels, true) ?: [];
                }
                return !$channels || (bool) array_intersect(array_map('strtolower', (array) $channels), ['sms', 'whatsapp', 'sms_whatsapp']);
            };

            if ((!$contacts->contains($hasUsablePhone)) && Schema::hasTable('notification_tags') && Schema::hasColumn('license_notifications', 'client_id')) {
                $source = 'client';
                $contacts = license_notification::query()
                    ->where('client_id', $client->id)
                    ->whereNull('license_id')
                    ->where('active', 1)
                    ->whereHas('tags', function ($tagQuery) use ($tagSlug) {
                        $tagQuery->where('slug', $tagSlug);
                    })
                    ->with('tags')
                    ->orderBy('position')
                    ->orderBy('id')
                    ->get();
            }

                    if ((!$contacts->contains($hasUsablePhone)) && !Schema::hasTable('notification_tags')) {
                $source = 'client';
                $contacts = collect([[
                    'name' => $client->complete_name ?: $client->name,
                    'phone' => $client->phone,
                    'channels' => ['sms'],
                ]]);
            }

            $recipients = [];
            $seen = [];
            foreach ($contacts as $contact) {
                $phone = is_array($contact) ? ($contact['phone'] ?? null) : $contact->phone;
                if (trim((string) $phone) === '') {
                    continue;
                }
                $normalizedPhone = $this->Income_NormalizePaymentReminderPhone($phone);
                $key = preg_replace('/\D+/', '', $normalizedPhone);
                if (isset($seen[$key])) {
                    continue;
                }
                $channels = is_array($contact) ? ($contact['channels'] ?? ['sms']) : ($contact->channels ?: ['sms']);
                if (is_string($channels)) {
                    $channels = json_decode($channels, true) ?: [];
                }
                $channels = array_values(array_unique(array_map('strtolower', (array) $channels)));
                if ($channels && !array_intersect($channels, ['sms', 'whatsapp', 'sms_whatsapp'])) {
                    continue;
                }
                $contactName = is_array($contact) ? ($contact['name'] ?? '') : ($contact->name ?? '');
                $recipients[] = [
                    'phone' => $normalizedPhone,
                    'name' => trim((string) $contactName) ?: $fallbackName,
                    'channels' => $channels ?: ['sms'],
                    'source' => $source,
                ];
                $seen[$key] = true;
            }

            return [
                'status' => 1,
                'message' => 'Numeros de recordatorio obtenidos',
                'recipients' => $recipients,
                'payment_link' => $income->payment_link,
            ];
        } catch (\Throwable $exception) {
            info('Income_GetPaymentReminderRecipients error: '.$exception->getMessage());
            return ['status' => 0, 'message' => $exception->getMessage()];
        }
    }

    public function Income_SendPaymentReminder($incomeId, $phone, $channel = 'sms'): array
    {
        try {
            $income = income::with('client')->find($incomeId);
            if (!$income) {
                return ['status' => 0, 'message' => 'El ingreso no existe.'];
            }
            if (!$this->Income_PaymentReminderAvailable($income)) {
                return ['status' => 0, 'message' => 'Este ingreso no tiene un link de pago disponible.'];
            }
            if (!$income->client || (int) $income->client->active !== 1) {
                return ['status' => 0, 'message' => 'El cliente no esta activo.'];
            }
            $channel = strtolower(trim((string) $channel));
            if (!in_array($channel, ['sms', 'whatsapp'], true)) {
                return ['status' => 0, 'message' => 'El canal de recordatorio no es valido.'];
            }

            $phone = $this->Income_NormalizePaymentReminderPhone($phone);
            $clientName = trim((string) ($income->client->complete_name ?: $income->client->name ?: $income->client_name));
            $recipientName = $this->Income_PaymentReminderRecipientName($income->id, $phone, $clientName);
            $message = $this->Income_PaymentReminderMessage($income, $income->client->complete_name ?: $income->client_name);
            if ($channel === 'sms') {
                $response = $this->TwilioSMS_SendMessage('+57', $phone, $message, null, [
                    'client_id' => $income->client_id,
                    'recipient_name' => $income->client->complete_name ?: $income->client_name,
                ]);
                return ($response['status'] ?? 0) === 1
                    ? ['status' => 1, 'message' => 'Recordatorio SMS enviado.']
                    : ['status' => 0, 'message' => $response['message'] ?? 'No fue posible enviar el SMS.'];
            }

            $conversation = $this->Notification_StartWhatsappConversation([
                'phone' => $phone,
                'client_id' => $income->client_id,
                'display_name' => $recipientName,
            ]);
            $conversationId = data_get($conversation, 'conversation.id');
            if (($conversation['status'] ?? 0) !== 1 || !$conversationId) {
                return ['status' => 0, 'message' => $conversation['message'] ?? 'No fue posible preparar WhatsApp.'];
            }
            $response = $this->Notification_SendWhatsappMessage($conversationId, [
                'content_sid' => config('notifications.overdue_payment_template_sid', 'HX9990ce79b043c2a8a8fc31aa3b220a46'),
                'content_variables' => $this->Income_PaymentReminderTemplateVariables(
                    $income,
                    $recipientName,
                    null,
                    $income->client->name ?: $income->client_name
                ),
            ]);

            return ($response['status'] ?? 0) === 1
                ? ['status' => 1, 'message' => 'Recordatorio WhatsApp enviado.']
                : ['status' => 0, 'message' => $response['message'] ?? 'No fue posible enviar WhatsApp.'];
        } catch (\Throwable $exception) {
            info('Income_SendPaymentReminder error: '.$exception->getMessage());
            return ['status' => 0, 'message' => $exception->getMessage()];
        }
    }

    //Send income
    public function Income_SendIncome(
        $income_id
        ,
        $receivers,
        $deferExternalOnSunday = false
    ) {
        $Response = array(
            'status' => 0,
            'message' => '',
            'data' => null
        );
        try {
            $income = income::find($income_id);
            if ($income == null) {
                $Response['message'] = 'Income not found';
                return $Response;
            }
            $client = $this->Client_GetClientById($income->client_id);
            if ($client['status'] == 0) {
                $Response['message'] = 'Client not found';
                return $Response;
            }
            $licenses = $this->Income_GetIncomeLicenses($income_id);
            if ($licenses['status'] == 0) {
                $Response['message'] = 'Licenses not found';
                return $Response;
            } else if ($licenses['data']->count() == 0) {
                $Response['message'] = 'Licenses not found';
                return $Response;
            }
            $income['licenses'] = $licenses['data'];
            $client = $client['data'];
            if ($client->active == 1) {
                $income_url = env('APP_URL') . 'client/payments/pay/' . $income->unique_id;
                $order_id = substr($income->unique_id, -10);
                //IA MESSAGE
                $Response = $this->OpenIA_MakeQuestion(
                    'Eres una empresa de software, debes escribir un mensaje publicitario hacia uno de tus clientes. Debes incentivar al cliente a consumir los servicios de ' . $income['licenses'][0]['service_name'] . ' Y explicarle por qué este servicio agrega valor a sus negocios. No más de 150 caracteres. Usa un lenguaje profesional, no agregues hashtags, sin llamados a la acción.'
                );
                if ($Response['status'] == 1) {
                    $ia_message = $Response['data'][0];
                } else {
                    $ia_message = 'Optimiza tu productividad y eficiencia con nuestra solución de software: automatización inteligente para simplificar tus procesos comerciales.';
                }
                /////
                $Mails = [];
                foreach ($receivers as $item) {
                    $Mails[] = [
                        'address' => $item['email'],
                        'name' => $income->client_name
                    ];
                }
                $MailData =
                    [
                        'subject' => ($income->state == 2 ? 'Orden de compra' : 'Cotización') . ' #' . $order_id,
                    ];
                $View = ($income->state == 2 ? 'mail.purchase_order' : 'mail.quotation_order');
                $ViewData = collect(
                    [
                        'income' => $income,
                        'client' => $client,
                        'ia_message' => $ia_message,
                        'income_url' => $income_url,
                        '_defer_external_on_sunday' => $deferExternalOnSunday,
                    ]
                );
                //get the last 10 characters of string
                $attachments = [
                    [
                        'path' => Storage::disk('incomes_pdfs')->path($income->unique_id . '.pdf'),
                        'name' => ($income->state == 2 ? 'Orden de compra' : 'Cotización') . $order_id . '.pdf'
                    ]
                ];
                $MailResponse = $this->SendMail_attach_array($MailData, $Mails, $View, $ViewData, $attachments);

                //Send SMS
                $Message = $this->Income_PaymentReminderMessage($income, $income->client_name);
                foreach ($receivers as $item) {
                    try {
                        if ($item['phone'] != null && $item['phone'] != '') {
                            $Response = $this->TwilioSMS_SendMessage(
                                '+57',
                                $item['phone'],
                                $Message,
                                null,
                                [
                                    'client_id' => $income->client_id,
                                    'recipient_name' => $income->client_name,
                                ]
                            );
                        }
                    } catch (\Exception $e) {
                        $Response['message'] = 'Income_SendIncome SMS: ' . $e->getMessage();
                    }
                }
                $Response['status'] = 1;

            }
        } catch (\Exception $e) {
            info('Income_SendIncome error: ' . $e->getMessage());
            $Response['message'] = 'Income_SendIncome: ' . $e->getMessage();
        }
        return $Response;
    }
    //Get income data for unlogged user
    public function Income_GetIncomeDataForPaymentUnlogged(
        $unique_id
    ) {
        $Response = array(
            'status' => 1,
            'message' => 'Error',
            'data' => [
                'able_to_pay' => false,
                'status' => 1
            ]
        );
        try {
            //Payment sould be pending or aproved
            $enable_states = [0, 2];
            $income = income::where('unique_id', $unique_id)->first();
            if ($income != null) {
                if ($income->payment_state == 0) {
                    if (in_array($income->state, $enable_states)) {
                        $licenses = income_license::where('income_id', $income->id)->get();
                        $licences_return_data = [];
                        foreach ($licenses as $item) {
                            $licences_return_data[] = [
                                'license_name' => $item->license_name,
                                'service_name' => $item->service_name,
                                'value' => $item->value,
                                'tax_name' => $item->tax_name,
                                'tax_value' => ($item['tax_value'] == null || $item['tax_value'] == '') ? 0 : ($item['tax_value']*100),
                                'description' => $item->description,
                                'total' => $item->total_string
                            ];
                        }
                        
                        // Calcular abonos y saldo pendiente
                        $total_advances = $income->income_advances()->sum('amount');
                        $balance_pending = $income->total - $total_advances;
                        
                        $income_return_data = [
                            'client_name' => $income->client_name,
                            'timely_payment' => $income->timely_payment,
                            'timely_payment_for_human' => Carbon::parse($income->timely_payment)->diffForHumans(),
                            'cutoff_date' => $income->cutoff_date,
                            'cutoff_date_for_human' => Carbon::parse($income->cutoff_date)->diffForHumans(),
                            'total' => $income->total_string,
                            'total_advances' => number_format($total_advances, 0, ',', '.'),
                            'balance_pending' => number_format($balance_pending, 0, ',', '.'),
                            'balance_pending_raw' => $balance_pending,
                            'has_advances' => $total_advances > 0,
                            'licenses' => $licences_return_data
                        ];
                        $Response = [
                            'status' => 1,
                            'message' => 'Income obtained',
                            'data' => [
                                'income' => $income_return_data,
                                'able_to_pay' => true
                            ]
                        ];
                    } else {
                        $Response['message'] = 'Income is not available for payment';
                        $Response['data']['status'] = 4;//Income not available for payment
                    }
                } else if ($income->payment_state != 0) {

                    $Response['message'] = 'Income is currently being processed';
                    $Response['data']['status'] = 3;//Income is currently being processed
                }
            } else {
                $Response['message'] = 'Income not found';
                $Response['data']['status'] = 2;//Income not found
            }

        } catch (\Exception $e) {
            info('Income_GetIncomeDataForPaymentUnlogged error: ' . $e->getMessage());
            $Response['message'] = 'Income_GetIncomeDataForPaymentUnlogged: ' . $e->getMessage();
        }
        return $Response;
    }
    //Create siigo invoice
    /**
     * Create a Siigo electronic invoice for an income.
     *
     * @param  \App\Models\income  $income
     * @param  bool  $markAsPaid  When true the invoice is created as immediately paid
     *                            (no due_date in payments). Used by the Nini integration
     *                            since recharges are already paid before the invoice is issued.
     */
    public function Income_CreateSiigoInvoice($income, bool $markAsPaid = false)
    {
        if ((int) $income->state < 2) {
            return [
                'status' => 0,
                'message' => 'Solo se pueden facturar ingresos aprobados, pagados o facturados',
                'data' => null,
            ];
        }

        $client = $income->client ?: client::find($income->client_id);
        if (!$client) {
            return [
                'status' => 0,
                'message' => 'El cliente del ingreso no existe',
                'data' => null,
            ];
        }
        if (!$client->isReadyForSiigo()) {
            return [
                'status' => 0,
                'message' => 'Completa la información del cliente antes de sincronizarlo con Siigo',
                'data' => ['missing_fields' => $client->siigo_missing_fields],
            ];
        }
        if (empty($client->siigo_id)) {
            $syncResponse = $this->Client_SyncToSiigoIfReady($client);
            if ($syncResponse['status'] == 0) {
                return [
                    'status' => 0,
                    'message' => $syncResponse['message'],
                    'data' => $syncResponse,
                ];
            }
        }

        $invoiceObservations = SanitizedHtml::plainText($income->getAttribute('description_html') ?? '');
        if ($invoiceObservations === '') {
            $invoiceObservations = trim((string) ($income->getAttribute('description') ?? ''));
        }
        if ($invoiceObservations === '') {
            $invoiceObservations = 'Factura generada automáticamente';
        }

        $licenses = $this->Income_GetIncomeLicenses($income->id)['data'];
        $items = [];
        foreach ($licenses as $license) {
            if($license->value <= 0){
                continue; // Skip items with zero value
            }
            $taxes = [];
            $service_code = "DS";
            if(
                $license->service_id == 1
                || $license->service_id == 2
                || $license->service_id == 3
                || $license->service_id == 5
                || $license->service_id == 9
            ){
                $service_code = "DS";
            }else if(
                $license->service_id == 7
            ){
                $service_code = "SAP";
            }else if(
                $license->service_id == 6
            ){
                $service_code = "UXUI";
            }else if(
                $license->service_id == 4
            ){
                $service_code = "POS";
            }else if(
                $license->service_id == 8
            ){
                $service_code = "SAP";
            }
            if ($license->tax_value == 0.19){
                $taxes[] = [
                    "id" => $this->Siggo_TaxAddId, // IVA 19%
                    "name" => $this->Siggo_TaxAddName,
                    "percentage" => 19,
                    "type" => "IVA"
                ];
            } else if ($license->tax_value == 2.5) {
                $taxes[] = [
                    "id" => $this->Siggo_TaxDiscountId, // IVA 2.5%
                    "name" => $this->Siggo_TaxDiscountName,
                    "percentage" => 2.5,
                    "type" => "IVA"
                ];
            }
            $description = SanitizedHtml::plainText($license->getAttribute('description_html') ?? '');
            if ($description === '') {
                $description = trim((string) ($license->getAttribute('description') ?? ''));
            }
            if ($description === '') {
                $description = trim((string) ($license->license_name ?? ''));
            }
            $service_name = trim((string) ($license->service_name ?? ''));
            if ($service_name !== '') {
                $description = $description !== ''
                    ? $service_name . ' - ' . $description
                    : $service_name;
            }
            $items[] = [
                "code" => $service_code, // Default product code for services
                "description" => $description,
                "quantity" => 1,
                "price" => floatval($license->value),
                "discount" => 0,
                "taxes" => $taxes,
            ];
        }

        // Get payment methods from Siigo
         /*
        $paymentMethodsResponse = $this->SiigoNew_GetPaymentMethods();
        if ($paymentMethodsResponse['status'] != 1) {
            info('Error getting Siigo payment methods: ' . json_encode($paymentMethodsResponse));
            return [
                'status' => 0,
                'message' => 'Error getting payment methods from Siigo',
                'data' => null
            ];
        }

        // Find the bank transfer payment method
       
        $bankTransferMethod = collect($paymentMethodsResponse['data'])->first(function ($method) {
            return strtolower($method['name']) === 'clientes nacionales';
        });

        if (!$bankTransferMethod) {
            info('Bank transfer payment method not found in Siigo');
            return [
                'status' => 0,
                'message' => 'Bank transfer payment method not found in Siigo',
                'data' => null
            ];
        }
        */
        // Set up payment with the correct payment method ID
        // When $markAsPaid is true we use today's date as due_date since
        // the invoice is already paid. Otherwise use the cutoff_date.
        $paymentEntry = [
            "id" => 1217,
            "value" => floatval($income->total),
            "due_date" => $markAsPaid
                ? Carbon::now()->format('Y-m-d')
                : Carbon::parse($income->cutoff_date)->format('Y-m-d'),
        ];

        $payments = [$paymentEntry];

        // Create Siigo electronic invoice
        $siigoResponse = $this->SiigoNew_CreateNewElectronicBill(
            Carbon::now(),
            $income->client_identification,
            0,
            $items,
            $payments,
            $invoiceObservations,
            (string) $income->unique_id
        );
        if ($siigoResponse['status'] == 1) {
            $income->siigo_invoice_id = $siigoResponse['data']['id'];
            $income->siigo_document_id = $siigoResponse['data']['document']['id'];
            $income->siigo_invoice_url = $siigoResponse['data']['public_url'];
            $income->bill_name = $income->bill_name != null ? $income->bill_name : $siigoResponse['data']['name'];
            $income->save();
            return [
                'status' => 1,
                'message' => 'Siigo invoice created successfully',
                'data' => $siigoResponse['data']
            ];
        } else {
            info('Error creating Siigo invoice: ' . json_encode($siigoResponse));
        }
        return [
            'status' => 0,
            'message' => 'Error creating Siigo invoice',
            'data' => null
        ];
    }

    //Update income payment data
    public function Income_UpdateIncomePaymentData(
        $income_id
        ,
        $payment_state
        ,
        $payment_date
        ,
        $payment_reference
        ,
        $bill_name
        ,
        $bill_final_value
        ,
        $notify_client = false
    ) {
        $Response = array(
            'status' => 0,
            'message' => 'Error',
            'data' => null
        );
        try {
            $paymentUpdate = DB::transaction(function () use (
                $income_id,
                $payment_state,
                $payment_date,
                $payment_reference,
                $bill_name,
                $bill_final_value
            ) {
                $income = income::where('id', $income_id)
                    ->lockForUpdate()
                    ->first();

                if ($income == null) {
                    return [null, false];
                }

                $was_paid = (int) $income->payment_state === 1;
                $income->state = 3;
                $income->payment_state = $payment_state;
                $income->payment_date = $payment_date;
                $income->payment_reference = $payment_reference;
                $income->bill_name = $bill_name;
                $income->bill_final_value = $bill_final_value;
                $income->save();

                return [$income, $was_paid];
            });
            $income = $paymentUpdate[0];
            $was_paid = $paymentUpdate[1];

            if ($income == null) {
                $Response['message'] = 'Income not found';
                return $Response;
            }

            if ($income->siigo_invoice_id == null && ($income->bill_name == null || $income->bill_name == '')) {
                $this->Income_CreateSiigoInvoice($income);
            }

            if ($notify_client && !$was_paid && (int) $payment_state === 1) {
                $notifyResponse = $this->Income_SendClientPaymentThanksEmail($income);
                if ($notifyResponse['status'] == 0) {
                    info('Income_UpdateIncomePaymentData notify warning: ' . $notifyResponse['message']);
                }
            }

            $Response['status'] = 1;
            $Response['message'] = 'Income payment data updated';
            $Response['data'] = $income;
        } catch (\Exception $e) {
            info('Income_UpdateIncomePaymentData error: ' . $e->getMessage());
            $Response['message'] = 'Income_UpdateIncomePaymentData: ' . $e->getMessage();
        }
        return $Response;
    }

    public function Income_SendClientPaymentThanksEmail($income)
    {
        $Response = [
            'status' => 0,
            'message' => 'Error',
            'data' => null
        ];
        try {
            $licenseIds = income_license::where('income_id', $income->id)->pluck('license_id');
            if ($licenseIds->count() == 0) {
                $Response['message'] = 'Income without licenses';
                return $Response;
            }

            $notifications = license_notification::whereIn('license_id', $licenseIds)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->get()
                ->unique('email')
                ->values();

            if ($notifications->count() == 0) {
                $Response['message'] = 'No notification emails found';
                return $Response;
            }

            $Mails = [];
            foreach ($notifications as $notification) {
                $Mails[] = [
                    'address' => $notification->email,
                    'name' => $income->client_name
                ];
            }

            $MailData = [
                'subject' => 'Confirmación de pago recibido #' . substr($income->unique_id, -10)
            ];
            $View = 'mail.client_income_payment_thanks';
            $ViewData = collect([
                'income' => $income,
            ]);

            $mailResponse = $this->SendMail($MailData, $Mails, $View, $ViewData, null);
            $Response['status'] = $mailResponse['status'];
            $Response['message'] = $mailResponse['message'];
            $Response['data'] = $mailResponse;
        } catch (\Exception $e) {
            info('Income_SendClientPaymentThanksEmail error: ' . $e->getMessage());
            $Response['message'] = 'Income_SendClientPaymentThanksEmail: ' . $e->getMessage();
        }
        return $Response;
    }
    //STATISTICS
    public function Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date)
    {
        $start_date = Carbon::parse($start_date)->startOfDay()->format('Y-m-d H:i:s');
        $end_date = Carbon::parse($end_date)->endOfDay()->format('Y-m-d H:i:s');
        $entries = collect();

        $advances = income_advance::with('income')
            ->whereHas('income', function ($query) {
                $query->whereNotIn('state', [1])->whereNull('deleted_at');
            })
            ->whereBetween('payment_date', [$start_date, $end_date])
            ->get();

        foreach ($advances as $advance) {
            if ($advance->income) {
                $entries->push([
                    'income' => $advance->income,
                    'payment_date' => Carbon::parse($advance->payment_date),
                    'amount' => (float) $advance->amount,
                ]);
            }
        }

        $payments = income_payment::with('income')
            ->where('payment_state', 1)
            ->whereHas('income', function ($query) {
                $query->whereNotIn('state', [1])->whereNull('deleted_at');
            })
            ->whereBetween('payment_date', [$start_date, $end_date])
            ->get();

        foreach ($payments as $payment) {
            if ($payment->income) {
                $entries->push([
                    'income' => $payment->income,
                    'payment_date' => Carbon::parse($payment->payment_date),
                    'amount' => (float) $payment->total,
                ]);
            }
        }

        $fullyPaidIncomes = income::query()
            ->whereIn('state', [3, 4])
            ->where('payment_state', 1)
            ->whereBetween('payment_date', [$start_date, $end_date])
            ->whereDoesntHave('income_advances')
            ->whereDoesntHave('income_payments', function ($query) {
                $query->where('payment_state', 1);
            })
            ->get();

        foreach ($fullyPaidIncomes as $income) {
            $paidAmount = $income->bill_final_value;
            $entries->push([
                'income' => $income,
                'payment_date' => Carbon::parse($income->payment_date),
                'amount' => (float) (
                    $paidAmount !== null && $paidAmount !== ''
                        ? $paidAmount
                        : $income->total
                ),
            ]);
        }

        return $entries;
    }

    public function Income_StatisticGetIncomeValuesByMonth($date)
    {
        $date = Carbon::parse($date);
        $current_month = 0;
        $year_average = 0;
        $difference = 0;
        try {
            $current_month_entries = $this->Income_StatisticGetPaidEntriesByDateRange(
                $date->copy()->startOfMonth(),
                $date->copy()->endOfMonth()
            );
            $current_month = $current_month_entries->sum('amount');
            $start_date = $date->copy()->subMonths(12)->startOfMonth();
            $end_date = $date->copy()->subMonth()->endOfMonth();
            $last_12_months_entries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
            $monthly_totals = $last_12_months_entries->groupBy(function ($entry) {
                return $entry['payment_date']->format('Y-m');
            })->map(function ($entries) {
                return $entries->sum('amount');
            });
            $year_average = $monthly_totals->isNotEmpty() ? $monthly_totals->avg() : 0;

            $difference_porcentage = ($year_average == 0 || $current_month == 0) ? 0 : (round((($current_month / $year_average) - 1) * 100, 2));
        } catch (\Exception $e) {
            info('Income_GetIncomeValuesByMonth error: ' . $e->getMessage());
        }
        return [
            'status' => 1,
            'data' => [
                'month' => $date->format('m'),
                'current_month' => number_format($current_month, 0, ',', '.'),
                'year_average' => number_format($year_average, 0, ',', '.'),
                'difference_porcentage' => $difference_porcentage
            ]
        ];
    }
    public function Income_StatisticGetIncomesByStatus($status)
    {
        try {
            //Ordenar por días vencidos (de mayor a menor) y luego por fecha de corte
            $incomes = income::with('client')->where('state', $status)->orderBy('cutoff_date', 'asc')->get();
            
            // Ordenar la colección por días vencidos de mayor a menor
            $incomes = $incomes->sortByDesc(function($income) {
                return $income->days_overdue;
            })->values();
            
            $total_items = $incomes->count();
            $total_value = $incomes->sum('total');
            return [
                'status' => 1,
                'message' => 'Ingresos obtenidos',
                'data' => [
                    'incomes' => $incomes,
                    'total_items' => $total_items,
                    'total_value' => number_format($total_value, 0, ',', '.')
                ]
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomesByStatus error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    public function Income_StatisticGetIncomesByMonthRange($start_date, $end_date)
    {
        $Response = [
            'status' => 1,
            'message' => '',
            'data' => [
                'incomes_by_month' => [],
                'incomes_count' => 0,
                'incomes_average' => 0,
                'incomes_max' => 0,
                'incomes_min' => 0,
                'incomes_total' => 0,
                'month_labels' => []
            ]
        ];
        try {
            $start_date = Carbon::parse($start_date)->startOfMonth();
            $end_date = Carbon::parse($end_date)->endOfMonth();
            $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
            $Response['data']['incomes_count'] = $paidEntries->pluck('income.id')->unique()->count();
            $Response['data']['incomes_total'] = round($paidEntries->sum('amount'));
            $Response['data']['incomes_total_string'] = number_format($Response['data']['incomes_total'], 0, ',', '.');
            $incomes = $paidEntries->pluck('income')->unique('id')->values();
            //get months range name
            $current_date = $start_date;
            while ($current_date <= $end_date) {
                $month = $current_date->format('Y-m');
                $Response['data']['month_labels'][] = strtoupper($current_date->format('M'));
                $month_total = $paidEntries->filter(function ($entry) use ($month) {
                    return $entry['payment_date']->format('Y-m') === $month;
                })->sum('amount');
                $Response['data']['incomes_by_month'][] = round($month_total);
                $current_date = $current_date->addMonth();
            }
            $Response['data']['incomes'] = $incomes;
            $Response['data']['incomes_by_month'] = collect($Response['data']['incomes_by_month']);
            $Response['data']['incomes_max'] = round($Response['data']['incomes_by_month']->max());
            $Response['data']['incomes_min'] = round($Response['data']['incomes_by_month']->min());
            $Response['data']['incomes_average'] = round($Response['data']['incomes_by_month']->avg());
            $Response['data']['incomes_average_string'] = number_format($Response['data']['incomes_average'], 0, ',', '.');
        } catch (\Exception $e) {
            info('Income_GetIncomesByMonthRange error: ' . $e->getMessage());
        }
        return $Response;
    }
    public function Income_StatisticGetIncomesByRecurrenceRange($start_date, $end_date)
    {
        $Response = [
            'status' => 1,
            'message' => '',
            'data' => [
                'date_from' => null,
                'date_to' => null,
                'months_count' => 0,
                'projected_total' => 0,
                'projected_total_string' => '0',
                'paid_total' => 0,
                'paid_total_string' => '0',
                'recurrence_details' => [],
            ],
        ];

        try {
            $start_date = Carbon::parse($start_date)->startOfMonth();
            $end_date = Carbon::parse($end_date)->endOfMonth();

            if ($start_date->greaterThan($end_date)) {
                return [
                    'status' => 0,
                    'message' => 'El inicio del rango no puede ser posterior al fin',
                ];
            }

            $monthsCount = (($end_date->year - $start_date->year) * 12) + ($end_date->month - $start_date->month) + 1;
            $groups = [];
            $ensureGroup = function ($recurrenceMonths) use (&$groups) {
                $recurrenceMonths = (int) $recurrenceMonths;
                if (!isset($groups[$recurrenceMonths])) {
                    $groups[$recurrenceMonths] = [
                        'recurrence_months' => $recurrenceMonths,
                        'active_license_count' => 0,
                        'projected_cycle_amount' => 0,
                        'paid_amount' => 0,
                        'paid_income_ids' => [],
                        'paid_license_ids' => [],
                    ];
                }

                return $recurrenceMonths;
            };

            $activeLicenses = license::query()
                ->where('active', 1)
                ->where('type', 1)
                ->where('recurrence_months', '>', 0)
                ->where('value', '>', 0)
                ->get(['id', 'value', 'recurrence_months']);

            foreach ($activeLicenses as $license) {
                $recurrenceMonths = $ensureGroup($license->recurrence_months);
                $groups[$recurrenceMonths]['active_license_count']++;
                $groups[$recurrenceMonths]['projected_cycle_amount'] += (float) $license->value;
            }

            $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
            foreach ($paidEntries as $entry) {
                $income = $entry['income'];
                $income->loadMissing('income_licenses');
                $incomeLines = $income->income_licenses;
                $incomeTotal = (float) $incomeLines->sum('total');
                if ($incomeTotal <= 0) {
                    continue;
                }

                foreach ($incomeLines->where('recurrence_months', '>', 0) as $line) {
                    $recurrenceMonths = $ensureGroup($line->recurrence_months);
                    $lineShare = (float) $entry['amount'] * ((float) $line->total / $incomeTotal);
                    $groups[$recurrenceMonths]['paid_amount'] += $lineShare;
                    $groups[$recurrenceMonths]['paid_income_ids'][$income->id] = true;
                    $groups[$recurrenceMonths]['paid_license_ids'][$line->license_id] = true;
                }
            }

            ksort($groups, SORT_NUMERIC);
            $projectedTotal = 0;
            $paidTotal = 0;
            $details = [];

            foreach ($groups as $group) {
                $recurrenceMonths = $group['recurrence_months'];
                $cycles = max((int) ceil($monthsCount / $recurrenceMonths), 1);
                $projectedCycleAmount = round($group['projected_cycle_amount']);
                $projectedAmount = $projectedCycleAmount * $cycles;
                $paidAmount = round($group['paid_amount']);

                switch ($recurrenceMonths) {
                    case 1:
                        $label = 'Mensual';
                        break;
                    case 2:
                        $label = 'Bimestral';
                        break;
                    case 3:
                        $label = 'Trimestral';
                        break;
                    case 6:
                        $label = 'Semestral';
                        break;
                    case 12:
                        $label = 'Anual';
                        break;
                    default:
                        $label = 'Cada '.$recurrenceMonths.' meses';
                        break;
                }

                $projectedTotal += $projectedAmount;
                $paidTotal += $paidAmount;
                $details[] = [
                    'recurrence_months' => $recurrenceMonths,
                    'label' => $label,
                    'active_license_count' => $group['active_license_count'],
                    'paid_license_count' => count($group['paid_license_ids']),
                    'cycle_count' => $cycles,
                    'projected_cycle_amount' => $projectedCycleAmount,
                    'projected_cycle_amount_string' => number_format($projectedCycleAmount, 0, ',', '.'),
                    'projected_amount' => $projectedAmount,
                    'projected_amount_string' => number_format($projectedAmount, 0, ',', '.'),
                    'paid_income_count' => count($group['paid_income_ids']),
                    'paid_amount' => $paidAmount,
                    'paid_amount_string' => number_format($paidAmount, 0, ',', '.'),
                ];
            }

            foreach ($details as &$detail) {
                $detail['paid_percentage'] = $detail['projected_amount'] > 0
                    ? round(($detail['paid_amount'] / $detail['projected_amount']) * 100, 2)
                    : 0;
                $detail['paid_percentage_string'] = number_format($detail['paid_percentage'], 2, ',', '.').'%' ;
            }
            unset($detail);

            $Response['data']['date_from'] = $start_date->format('Y-m-d');
            $Response['data']['date_to'] = $end_date->format('Y-m-d');
            $Response['data']['months_count'] = $monthsCount;
            $Response['data']['projected_total'] = $projectedTotal;
            $Response['data']['projected_total_string'] = number_format($projectedTotal, 0, ',', '.');
            $Response['data']['paid_total'] = $paidTotal;
            $Response['data']['paid_total_string'] = number_format($paidTotal, 0, ',', '.');
            $Response['data']['recurrence_details'] = $details;
        } catch (\Exception $e) {
            info('Income_StatisticGetIncomesByRecurrenceRange error: '.$e->getMessage());
            $Response['status'] = 0;
            $Response['message'] = $e->getMessage();
        }

        return $Response;
    }
    public function Income_StatisticGetSalesByMonthRange($start_date, $end_date)
    {
        $Response = [
            'status' => 1,
            'message' => '',
            'data' => [
                'incomes_by_month' => [],
                'incomes_count' => 0,
                'incomes_average' => 0,
                'incomes_max' => 0,
                'incomes_min' => 0,
                'incomes_total' => 0,
                'month_labels' => []
            ]
        ];
        try {
            $start_date = Carbon::parse($start_date)->startOfMonth();
            $end_date = Carbon::parse($end_date)->endOfMonth();
            $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
            $salesEntries = $paidEntries->map(function ($entry) {
                $entry['income']->loadMissing('income_licenses.license');
                $incomeLines = $entry['income']->income_licenses;
                $incomeTotal = (float) $incomeLines->sum('total');
                if ($incomeTotal <= 0) {
                    return null;
                }

                $salesLinesTotal = (float) $incomeLines->filter(function ($line) {
                    return $line->license && (string) $line->license->type === '2';
                })->sum('total');
                if ($salesLinesTotal <= 0) {
                    return null;
                }

                $entry['amount'] = (float) $entry['amount'] * ($salesLinesTotal / $incomeTotal);
                return $entry;
            })->filter()->values();
            $Response['data']['incomes_count'] = $salesEntries->pluck('income.id')->unique()->count();
            $Response['data']['incomes_total'] = round($salesEntries->sum('amount'));
            $incomes = $salesEntries->pluck('income')->unique('id')->values();
            $current_date = $start_date;
            while ($current_date <= $end_date) {
                $month = $current_date->format('Y-m');
                $Response['data']['month_labels'][] = strtoupper($current_date->format('M'));
                $month_total = $salesEntries->filter(function ($entry) use ($month) {
                    return $entry['payment_date']->format('Y-m') === $month;
                })->sum('amount');
                $Response['data']['incomes_by_month'][] = round($month_total);
                $current_date = $current_date->addMonth();
            }
            $Response['data']['incomes'] = $incomes;
            $Response['data']['incomes_by_month'] = collect($Response['data']['incomes_by_month']);
            $Response['data']['incomes_max'] = round($Response['data']['incomes_by_month']->max());
            $Response['data']['incomes_min'] = round($Response['data']['incomes_by_month']->min());
            $Response['data']['incomes_average'] = round($Response['data']['incomes_by_month']->avg());
        } catch (\Exception $e) {
            info('Income_GetSalesByMonthRange error: ' . $e->getMessage());
        }
        return $Response;
    }
    public function Income_StatisticGetIncomesByClientDateRange($start_date, $end_date)
    {
        $Response = [
            'status' => 1,
            'message' => '',
            'data' => [
                'clients' => [],
                'client_labels' => [],
                'incomes_by_client' => [],
                'incomes_total' => 0,
                'incomes_count' => 0
            ]
        ];
        try {
            $start_date = Carbon::parse($start_date)->startOfMonth();
            $end_date = Carbon::parse($end_date)->endOfMonth();
            $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
            $merged = [];
            foreach ($paidEntries as $entry) {
                $income = $entry['income'];
                $clientId = $income->client_id;
                if (!isset($merged[$clientId])) {
                    $merged[$clientId] = [
                        'client_name' => $income->client_name,
                        'total_income' => 0,
                    ];
                }
                $merged[$clientId]['total_income'] += (float) $entry['amount'];
            }
            $incomes = collect($merged)->sortByDesc('total_income')->take(10)->values();

            $Response['data']['incomes_count'] = $incomes->count();
            $Response['data']['incomes_total'] = round($paidEntries->sum('amount'));
            $Response['data']['incomes_total_string'] = number_format($Response['data']['incomes_total'], 0, ',', '.');

            foreach ($incomes as $income) {
                $Response['data']['client_labels'][] = $income['client_name'];
                $Response['data']['incomes_by_client'][] = round($income['total_income']);
            }
            
            $Response['data']['clients'] = $incomes;
        } catch (\Exception $e) {
            info('Income_StatisticGetIncomesByClientDateRange error: ' . $e->getMessage());
        }
        return $Response;
    }
    public function Income_StatisticGetIncomesByLicenseTagDateRange($start_date, $end_date)
    {
        $start_date = Carbon::parse($start_date)->startOfMonth();
        $end_date = Carbon::parse($end_date)->endOfMonth();
        $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($start_date, $end_date);
        $incomeIds = $paidEntries
            ->map(fn($entry) => $entry['income']->id)
            ->filter()
            ->unique()
            ->values()
            ->all();
        $incomeLines = $incomeIds === []
            ? collect()
            : income_license::with(['license' => function($query){
                $query->withTrashed()->with('tags:id,name');
            }])
                ->whereIn('income_id', $incomeIds)
                ->get()
                ->groupBy('income_id');

        $tagTotals = [];
        $tagLabels = [];
        foreach ($paidEntries as $entry) {
            $incomeId = $entry['income']->id;
            $lines = $incomeLines->get($incomeId, collect());
            $weights = [];
            $labels = [];
            $addLineWeight = function($line, float $weight) use (&$weights, &$labels){
                if($weight <= 0) return;
                $tags = $line->license ? $line->license->tags : collect();
                if($tags->isEmpty()){
                    $weights['untagged'] = ($weights['untagged'] ?? 0) + $weight;
                    $labels['untagged'] = 'Sin etiqueta';
                    return;
                }

                $weightPerTag = $weight / $tags->count();
                foreach($tags as $tag){
                    $key = (string) $tag->id;
                    $weights[$key] = ($weights[$key] ?? 0) + $weightPerTag;
                    $labels[$key] = $tag->name;
                }
            };

            foreach($lines as $line){
                $addLineWeight($line, max((float) $line->total, 0));
            }
            if($weights === [] && $lines->isNotEmpty()){
                foreach($lines as $line) $addLineWeight($line, 1);
            }
            if($weights === []){
                $weights['untagged'] = 1;
                $labels['untagged'] = 'Sin etiqueta';
            }

            $weightTotal = array_sum($weights);
            $amount = (float) $entry['amount'];
            foreach($weights as $key => $weight){
                $tagTotals[$key] = ($tagTotals[$key] ?? 0) + ($amount * $weight / $weightTotal);
                $tagLabels[$key] = $labels[$key];
            }
        }

        $incomesTotal = (int) round($paidEntries->sum('amount'));
        $roundedTagTotals = [];
        $remainders = [];
        foreach($tagTotals as $key => $amount){
            $roundedTagTotals[$key] = (int) floor(max(0, $amount));
            $remainders[$key] = max(0, $amount) - $roundedTagTotals[$key];
        }
        $remainingAmount = $incomesTotal - array_sum($roundedTagTotals);
        arsort($remainders, SORT_NUMERIC);
        foreach(array_keys($remainders) as $key){
            if($remainingAmount <= 0) break;
            $roundedTagTotals[$key]++;
            $remainingAmount--;
        }

        $tagKeys = array_keys($roundedTagTotals);
        usort($tagKeys, function($left, $right) use ($roundedTagTotals, $tagLabels){
            return ($roundedTagTotals[$right] <=> $roundedTagTotals[$left])
                ?: strcasecmp($tagLabels[$left], $tagLabels[$right]);
        });
        $labels = [];
        $amounts = [];
        $tagIds = [];
        foreach($tagKeys as $key){
            if($roundedTagTotals[$key] <= 0) continue;
            $labels[] = $tagLabels[$key];
            $amounts[] = $roundedTagTotals[$key];
            $tagIds[] = $key === 'untagged' ? null : (int) $key;
        }

        return [
            'status' => 1,
            'message' => '',
            'data' => [
                'tag_ids' => $tagIds,
                'tag_labels' => $labels,
                'incomes_by_tag' => $amounts,
                'incomes_total' => $incomesTotal,
                'incomes_total_string' => number_format($incomesTotal, 0, ',', '.'),
            ],
        ];
    }
    public function Income_GetIncomesByStateDateRangeReport(
        $date_from
        ,
        $date_to
        ,
        $states
    ) {
        $Reponse = [
            'status' => 0,
            'message' => 'No se encontraron usuarios',
            'data' => []
        ];
        try {
            $date_from = Carbon::parse($date_from);
            $date_to = Carbon::parse($date_to);
            $Reponse = $this->Income_GetIncomesByStateDateRange(
                $date_from
                ,
                $date_to
                ,
                $states
            );
            if ($Reponse['status'] == 0) {
                return $Reponse;
            }
            $incomes = $Reponse['data'];
            $date_diff = $date_to->diffInDays($date_from);
            if ($date_diff < 31) {
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->created_at)->format('d M Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per day
                    return [
                        'label' => $grupped_incomes->first()->created_at->format('d M Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                $all_days = collect();
                $current_day = $date_from->copy();
                while ($current_day->lessThanOrEqualTo($date_to)) {
                    $all_days->put($current_day->format('Y-m-d'), [
                        'label' => $current_day->format('d M Y'),
                        'total' => 0
                    ]);
                    $current_day->addDay();
                }
                $report = $all_days->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            } else if ($date_diff < 365) {
                //sum income by month
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->created_at)->format('M Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per month
                    return [
                        'label' => $grupped_incomes->first()->created_at->format('M Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                // Generate an array of all months within the range
                $all_months = collect();
                $current_month = $date_from->copy();
                while ($current_month->lessThanOrEqualTo($date_to)) {
                    $all_months->put($current_month->format('Y-m'), [
                        'label' => $current_month->format('M Y'),
                        'total' => 0
                    ]);
                    $current_month->addMonth();
                }
                $report = $all_months->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            } else {
                //sum income by year
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->created_at)->format('Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per year
                    return [
                        'label' => $grupped_incomes->first()->created_at->format('Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                // Generate an array of all years within the range
                $all_years = collect();
                $current_year = $date_from->copy();
                while ($current_year->lessThanOrEqualTo($date_to)) {
                    $all_years->put($current_year->format('Y'), [
                        'label' => $current_year->format('Y'),
                        'total' => 0
                    ]);
                    $current_year->addYear();
                }
                $report = $all_years->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            }
            Storage::disk('reports')->put('incomes' . Session::get('user')['unique_id'] . '.json', json_encode($incomes));
            $Reponse = [
                'status' => 1,
                'message' => 'Reporte de empleados obtenido',
                'data' => [
                    'incomes' => $incomes,
                    'report' => $report
                ]
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomesByStateDateRangeReport error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
        return $Reponse;
    }
    public function Income_GetIncomesByStateDateRange(
        $date_from
        ,
        $date_to
        ,
        $states
    ) {
        try {
            $incomes = income::
                with([
                    'client',
                    'income_licenses' => function ($query) {
                        $query->with(['employee']);
                    }
                ])
                ->where(function ($query) use ($date_from, $date_to) {
                    $query->where(function ($query) use ($date_from, $date_to) {
                        $query->whereDate('created_at', '>=', $date_from)
                            ->whereDate('created_at', '<=', $date_to);
                    });
                    $query->orWhere(function ($query) use ($date_from, $date_to) {
                        $query->whereDate('payment_date', '>=', $date_from)
                            ->whereDate('payment_date', '<=', $date_to);
                    });
                })
                ->whereIn('state', $states)
                ->orderBy('created_at', 'asc')
                ->get();
            return [
                'status' => 1,
                'message' => 'Usuarios obtenidos',
                'data' => $incomes
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomesByStateDateRange error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    public function Income_GetIncomesPayedByDateRangeReport(
        $date_from
        ,
        $date_to
    ) {
        $Reponse = [
            'status' => 0,
            'message' => 'No se encontraron usuarios',
            'data' => []
        ];
        try {
            $date_from = Carbon::parse($date_from)->startOfDay();
            $date_to = Carbon::parse($date_to)->endOfDay();
            $Reponse = $this->Income_GetIncomesPayedByDateRange(
                $date_from
                ,
                $date_to
            );
            if ($Reponse['status'] == 0) {
                return $Reponse;
            }
            $incomes = $Reponse['data'];
            $date_diff = $date_to->diffInDays($date_from);
            if ($date_diff < 31) {
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->payment_date)->format('d M Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per day
                    return [
                        'label' => Carbon::parse($grupped_incomes->first()->payment_date)->format('d M Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                $all_days = collect();
                $current_day = $date_from->copy();
                while ($current_day->lessThanOrEqualTo($date_to)) {
                    $all_days->put($current_day->format('Y-m-d'), [
                        'label' => $current_day->format('d M Y'),
                        'total' => 0
                    ]);
                    $current_day->addDay();
                }
                $report = $all_days->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            } else if ($date_diff < 365) {
                //sum income by month
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->payment_date)->format('M Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per month
                    return [
                        'label' => Carbon::parse(Carbon::parse($grupped_incomes->first()->payment_date))->format('M Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                // Generate an array of all months within the range
                $all_months = collect();
                $current_month = $date_from->copy();
                while ($current_month->lessThanOrEqualTo($date_to)) {
                    $all_months->put($current_month->format('Y-m'), [
                        'label' => $current_month->format('M Y'),
                        'total' => 0
                    ]);
                    $current_month->addMonth();
                }
                $report = $all_months->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            } else {
                //sum income by year
                $report = $incomes->groupBy(function ($date) {
                    return Carbon::parse($date->payment_date)->format('Y');
                })->map(function ($grupped_incomes) {
                    // Return the count of incomes per year
                    return [
                        'label' => Carbon::parse($grupped_incomes->first()->payment_date)->format('Y') . ' - ' . $grupped_incomes->sum('total'),
                        'total' => $grupped_incomes->sum('total'),
                    ];
                });
                // Generate an array of all years within the range
                $all_years = collect();
                $current_year = $date_from->copy();
                while ($current_year->lessThanOrEqualTo($date_to)) {
                    $all_years->put($current_year->format('Y'), [
                        'label' => $current_year->format('Y'),
                        'total' => 0
                    ]);
                    $current_year->addYear();
                }
                $report = $all_years->map(function ($year) use ($report) {
                    // If the year exists in the report, update the total
                    if ($report->has($year['label'])) {
                        $year['total'] = $report->get($year['label'])['total'];
                    }
                    return $year;
                });
            }
            $Reponse = [
                'status' => 1,
                'message' => 'Reporte de empleados obtenido',
                'data' => [
                    'incomes' => $incomes,
                    'report' => $report
                ]
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomesPayedByDateRangeReport error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
        return $Reponse;
    }
    public function Income_GetIncomesPayedByDateRange(
        $date_from
        ,
        $date_to
    ) {
        try {
            //$payed incomes 
            $incomes = income::
                with([
                    'client',
                    'income_licenses' => function ($query) {
                        $query->with(['employee']);
                    }
                ])
                ->whereDate('payment_date', '>=', $date_from)
                ->whereDate('payment_date', '<=', $date_to)
                ->whereIn('state', [3, 4])
                ->orderBy('payment_date', 'asc')
                ->get();
            return [
                'status' => 1,
                'message' => 'Usuarios obtenidos',
                'data' => $incomes
            ];
        } catch (\Exception $e) {
            info('Income_GetIncomesPayedByDateRange error: ' . $e->getMessage());
            return [
                'status' => 0,
                'message' => $e->getMessage()
            ];
        }
    }
    public function Income_UpdateIncomeState(
        $income_id
        ,
        $state
    ) {
        $Response = array(
            'status' => 0,
            'message' => 'Error',
            'data' => null
        );
        try {
            $income = income::
                with([
                    'client' => function ($query) {
                        $query->with(['country']);
                    }
                ])
                ->find($income_id);
            if ($income == null) {
                $Response['message'] = 'Income not found';
                return $Response;
            }

            $last_state = (int) $income->state;
            $state = (int) $state;
            $income->state = $state;
            if ($last_state === 3 && $state !== 3) {
                $income->payment_state = 0;
                $income->payment_date = null;
            }
            $income->save();

            if ($this->Income_UsesPurchaseOrderPdf($last_state) !== $this->Income_UsesPurchaseOrderPdf($state)) {
                if ($this->Income_UsesPurchaseOrderPdf($state)) {
                    $url = url('/') . '/client/payments/pay/' . $income->unique_id;
                    QrCode::format('png')->size(500)->generate($url, Storage::disk('incomes_qr')->path($income->unique_id . '.png'));
                    $this->Income_CreateOrderPurchasePdf($income, $income->client);
                } else {
                    $this->Income_CreateOrderQuotationPdf($income, $income->client);
                }
            }

            $Response['status'] = 1;
            $Response['message'] = 'Income state updated';
            $Response['data'] = $income;
        } catch (\Exception $e) {
            info('Income_UpdateIncomeState error: ' . $e->getMessage());
            $Response['message'] = 'Income_UpdateIncomeState: ' . $e->getMessage();
        }
        return $Response;
    }
    
    /**
     * Get overdue static incomes that need payment reminders
     * Sends reminders on: day of expiration, 5 days after, and 10+ days after (daily)
     */
    public function Income_GetOverdueStaticIncomes()
    {
        $Response = [
            'status' => 0,
            'message' => 'Error',
            'data' => collect(),
            'portfolio' => collect(),
        ];
        
        try {
            $today = Carbon::now()->startOfDay();
            
            // Get all overdue incomes from static licenses (2 = approved, not paid)
            $incomes = income::query()
                // Only unpaid invoices
                ->whereIn('state', [2])
                // Only where cutoff_date has passed
                ->where('cutoff_date', '<', $today)
                // Load necessary relationships
                ->with([
                    'client' => function($query) {
                        $query->where('active', 1);
                    },
                    'income_licenses.license' => function($query) {
                        // Only static licenses (type = 2)
                        $query->where('type', 2);
                    },
                    'income_licenses'
                ])
                // Only incomes that have at least one static license
                ->whereHas('income_licenses.license', function($query) {
                    $query->where('type', 2);
                })
                // Only incomes from active clients
                ->whereHas('client', function($query) {
                    $query->where('active', 1);
                })
                ->get();
            
            // Calculate days overdue for each income
            $incomes->each(function($income) use ($today) {
                $cutoffDate = Carbon::parse($income->cutoff_date)->startOfDay();
                $income->days_overdue = (int) $cutoffDate->diffInDays($today);
            });
            
            $Response['status'] = 1;
            $Response['message'] = 'Overdue static incomes retrieved';
            $Response['data'] = $incomes;
            
        } catch (\Exception $e) {
            info('Income_GetOverdueStaticIncomes error: ' . $e->getMessage());
            $Response['message'] = 'Income_GetOverdueStaticIncomes: ' . $e->getMessage();
        }
        
        return $Response;
    }

    private function Income_PaymentReminderChannelForDaysOverdue(int $daysOverdue): ?string
    {
        $channelsByDay = [
            0 => 'email',
            1 => 'whatsapp',
            3 => 'whatsapp',
            5 => 'sms',
            7 => 'email',
            10 => 'whatsapp',
            12 => 'sms',
            15 => 'email',
            18 => 'whatsapp',
            21 => 'sms',
            25 => 'email',
            28 => 'whatsapp',
            30 => 'email',
            33 => 'whatsapp',
            36 => 'sms',
            39 => 'whatsapp',
            42 => 'email',
            45 => 'whatsapp',
            48 => 'sms',
            52 => 'email',
            56 => 'whatsapp',
            60 => 'email',
        ];

        return $daysOverdue > 60 ? 'whatsapp' : ($channelsByDay[$daysOverdue] ?? null);
    }

    /**
     * Get all overdue incomes (both static and recurring) for payment reminders.
     */
    public function Income_GetAllOverdueIncomes()
    {
        $Response = [
            'status' => 0,
            'message' => 'Error',
            'data' => collect()
        ];
        
        try {
            $today = Carbon::now()->startOfDay();
            
            // Get all overdue incomes regardless of license type (2 = approved, not paid)
            $incomes = income::query()
                // Only unpaid invoices
                ->whereIn('state', [2])
                // Include the expiration day as day 0 of the reminder cadence.
                ->where('cutoff_date', '<=', $today)
                // Load necessary relationships
                ->with([
                    'client' => function($query) {
                        $query->where('active', 1);
                    },
                    'income_licenses.license',
                    'income_licenses'
                ])
                // Only incomes that have licenses
                ->whereHas('income_licenses.license')
                // Only incomes from active clients
                ->whereHas('client', function($query) {
                    $query->where('active', 1);
                })
                ->get();
            
            $incomes->each(function ($income) use ($today) {
                $cutoffDate = Carbon::parse($income->cutoff_date)->startOfDay();
                $daysOverdue = max(0, (int) $cutoffDate->diffInDays($today));
                $income->days_overdue = $daysOverdue;
                $income->reminder_channel = $this->Income_PaymentReminderChannelForDaysOverdue($daysOverdue);
            });
            $portfolio = $incomes->values();
            $incomes = $portfolio->filter(function ($income) {
                return $income->reminder_channel !== null;
            })->values();

            $Response['status'] = 1;
            $Response['message'] = 'All overdue incomes retrieved';
            $Response['data'] = $incomes;
            $Response['portfolio'] = $portfolio;
            
        } catch (\Exception $e) {
            info('Income_GetAllOverdueIncomes error: ' . $e->getMessage());
            $Response['message'] = 'Income_GetAllOverdueIncomes: ' . $e->getMessage();
        }
        
        return $Response;
    }
}