<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Session;

use App\Models\license;
use App\Models\license_tag;
use App\traits\licenses_trait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class licenses_controller extends Controller
{
    use licenses_trait;
    //Add License
    public function add_license(Request $request){
        $Response = $this->License_Addlicense(
            $request->state,
            $request->client_id,
            $request->name,
            $request->service_id,
            $request->employee_id,
            $request->value,
            $request->description,
            $request->type,
            $request->recurrence_months,
            $request->billing_day,
            $request->days_to_expire,
            $request->next_billing_date,
            $request->last_payed_date,
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Update License
    public function update_license(Request $request){
        $Response = $this->License_UpdateLicense(
            $request->id,
            $request->state,
            $request->client_id,
            $request->name,
            $request->service_id,
            $request->employee_id,
            $request->value,
            $request->description,
            $request->type,
            $request->recurrence_months,
            $request->billing_day,
            $request->days_to_expire,
            $request->next_billing_date,
            $request->last_payed_date,
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Update Licenses Comission
    public function update_license_comission(Request $request){
        $Response = $this->License_UpdateLicenseComission(
            $request->id,
            $request->comission
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Update License Details
    public function update_license_details(Request $request){
        $Response = $this->License_UpdateLicenseDetails(
            $request->id,
            $request->type,
            $request->recurrence_months,
            $request->billing_day,
            $request->days_to_expire,
            $request->next_billing_date,
            $request->last_payed_date
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Get License page
    public function get_page(Request $request){
        if($request->has('include_untagged')){
            $request->merge(['include_untagged' => $request->boolean('include_untagged')]);
        }

        $validator = Validator::make($request->all(), [
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer', 'distinct', 'exists:license_tags,id'],
            'include_untagged' => ['sometimes', 'boolean'],
        ], [
            'tag_ids.array' => 'El filtro de etiquetas no es válido.',
            'tag_ids.*.exists' => 'Una de las etiquetas seleccionadas ya no existe.',
            'include_untagged.boolean' => 'El filtro de etiquetas no es válido.',
        ]);
        if($validator->fails()){
            return response()->json([
                'status' => 0,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $Response = $this->License_GetPage(
            $request->pagination,
            $request->search,
            $request->state,
            true,
            $request->input('tag_ids', []),
            $request->boolean('include_untagged')
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function get_tags(){
        return [
            'status' => 1,
            'tags' => license_tag::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
    public function add_tag(Request $request){
        $tagData = $this->validateTagData($request);
        if($tagData instanceof JsonResponse) return $tagData;

        $tag = license_tag::create($tagData);
        return ['status' => 1, 'message' => 'Etiqueta creada', 'tag' => $tag];
    }
    public function update_tag(Request $request){
        $idValidator = Validator::make($request->all(), [
            'id' => ['required', 'integer', 'exists:license_tags,id'],
        ], [
            'id.required' => 'Selecciona una etiqueta válida.',
            'id.exists' => 'La etiqueta ya no existe.',
        ]);
        if($idValidator->fails()){
            return response()->json(['status' => 0, 'message' => $idValidator->errors()->first()], 422);
        }

        $tag = license_tag::findOrFail((int) $idValidator->validated()['id']);
        $tagData = $this->validateTagData($request, (int) $tag->id);
        if($tagData instanceof JsonResponse) return $tagData;

        $tag->update($tagData);
        return ['status' => 1, 'message' => 'Etiqueta actualizada', 'tag' => $tag->fresh()];
    }
    public function delete_tag(Request $request){
        $validator = Validator::make($request->all(), [
            'id' => ['required', 'integer', 'exists:license_tags,id'],
        ], [
            'id.required' => 'Selecciona una etiqueta válida.',
            'id.exists' => 'La etiqueta ya no existe.',
        ]);
        if($validator->fails()){
            return response()->json(['status' => 0, 'message' => $validator->errors()->first()], 422);
        }

        license_tag::findOrFail((int) $validator->validated()['id'])->delete();
        return ['status' => 1, 'message' => 'Etiqueta eliminada'];
    }
    public function sync_license_tags(Request $request){
        if(is_string($request->input('tag_ids'))){
            $decodedTagIds = json_decode($request->input('tag_ids'), true);
            if(json_last_error() === JSON_ERROR_NONE && is_array($decodedTagIds)){
                $request->merge(['tag_ids' => $decodedTagIds]);
            }
        }

        $validator = Validator::make($request->all(), [
            'license_id' => ['required', 'integer', 'exists:licenses,id'],
            'tag_ids' => ['present', 'array'],
            'tag_ids.*' => ['integer', 'distinct', 'exists:license_tags,id'],
        ], [
            'license_id.required' => 'Selecciona una licencia válida.',
            'license_id.exists' => 'La licencia ya no existe.',
            'tag_ids.present' => 'La lista de etiquetas es obligatoria.',
            'tag_ids.array' => 'La lista de etiquetas no es válida.',
            'tag_ids.*.exists' => 'Una de las etiquetas seleccionadas ya no existe.',
        ]);
        if($validator->fails()){
            return response()->json(['status' => 0, 'message' => $validator->errors()->first()], 422);
        }

        $data = $validator->validated();
        $license = license::findOrFail((int) $data['license_id']);
        DB::transaction(function() use ($license, $data){
            $license->tags()->sync($data['tag_ids']);
        });

        return [
            'status' => 1,
            'message' => 'Etiquetas actualizadas',
            'tags' => $license->tags()->orderBy('name')->get(['license_tags.id', 'license_tags.name']),
        ];
    }
    private function validateTagData(Request $request, ?int $tagId = null): array|JsonResponse
    {
        $nameInput = $request->input('name', '');
        $name = is_string($nameInput)
            ? trim(preg_replace('/\s+/u', ' ', $nameInput) ?? '')
            : '';
        $slug = Str::slug($name);
        $slugRule = Rule::unique('license_tags', 'slug');
        if($tagId !== null) $slugRule->ignore($tagId);

        $validator = Validator::make([
            'name' => $name,
            'slug' => $slug,
        ], [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:120', $slugRule],
        ], [
            'name.required' => 'Escribe el nombre de la etiqueta.',
            'name.max' => 'La etiqueta no puede superar los 100 caracteres.',
            'slug.required' => 'El nombre debe incluir al menos una letra o un número.',
            'slug.unique' => 'Ya existe una etiqueta con ese nombre.',
        ]);
        if($validator->fails()){
            return response()->json(['status' => 0, 'message' => $validator->errors()->first()], 422);
        }

        return ['name' => $name, 'slug' => $slug];
    }
    //Get License page by client id
    public function get_page_by_client_id(Request $request){
        $Response = $this->License_GetPageByClientId(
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
    //get all licenses
    public function get_all(){
        $Response = $this->License_GetAll();
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Get license by id
    public function get_license_by_id(Request $request){
        $Response = $this->License_GetLicenseById(
            $request->license_id,
            $request->search,
            true
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    //get license by employee id
    public function get_license_by_employee_id(Request $request){
        $Response = $this->License_GetLicenseByEmployeeId(
            $request->employee_id,
            $request->search,
            false
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    //get license by client id
    public function get_license_by_client_id(Request $request){
        $Response = $this->License_GetLicenseByClientId(
            $request->client_id,
            $request->search,
            false
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    //Delete License
    public function delete_license(Request $request){
        $Response = $this->License_DeleteLicense(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    //Restore License
    public function restore_license(Request $request){
        $Response = $this->License_RestoreLicense(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    // Get by user key
    public function get_license_by_user_key(Request $request){
        $Response = $this->License_GetLicenseByUserKey(
            $request->user_key,
            $request->password_key,
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function get_license_by_user_keys(Request $request){
        $Response = $this->License_GetLicenseByUserKeys(
            $request->credentials
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function add_license_document(Request $request){
        $Response = $this->License_AddLicenseDocument(
            $request->license_id,
            $request->name,
            $request->file
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function get_license_documents(Request $request){
        $Response = $this->License_GetLicenseDocuments(
            $request->license_id,
            $request->search
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function update_license_document(Request $request){
        $Response = $this->License_UpdateLicenseDocument(
            $request->id,
            $request->name
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function delete_license_document(Request $request){
        $Response = $this->License_DeleteLicenseDocument(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function add_license_notification(Request $request){
        $type = strtolower((string) $request->input('type'));
        $value = $request->input('value');
        $Response = $this->License_AddLicenseNotification(
            $request->license_id,
            $type === 'email' ? $value : $request->email,
            $type === 'phone' ? $value : $request->phone,
            $request->state,
            $request->name,
            $request->channels ?? $request->channel,
            $request->tag_ids ?? $request->tags
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function get_license_notifications(Request $request){
        $Response = $this->License_GetLicenseNotifications(
            $request->license_id,
            $request->search,
            true
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function get_license_notifications_by_license_ids(Request $request){
        $Response = $this->License_GetLicenseNotificationsByLicensesIds(
            $request->license_ids
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function update_license_notification(Request $request){
        $type = strtolower((string) $request->input('type'));
        $value = $request->input('value');
        $Response = $this->License_UpdateLicenseNotification(
            $request->id,
            $type === 'email' ? $value : $request->email,
            $type === 'phone' ? $value : $request->phone,
            $request->state,
            $request->name,
            $request->channels ?? $request->channel,
            $request->tag_ids ?? $request->tags
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function delete_license_notification(Request $request){
        $Response = $this->License_DeleteLicenseNotification(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function restore_license_notification(Request $request){
        $Response = $this->License_RestoreLicenseNotification(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function force_delete_license_notification(Request $request){
        $Response = $this->License_ForceDeleteLicenseNotification(
            $request->id
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
    public function change_license_notification_position(Request $request){
        $Response = $this->License_ChangeLicenseNotificationPosition(
            $request->id,
            $request->direction
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);    
    }
    public function get_licenses_by_date_range_report(Request $request){
        $Response = $this->License_GetLicensesByDateRangeReport(
            $request->fromDate
            ,$request->toDate
        );
        if($Response['status'] == 1){
            return $Response;
        }
        return \Response::json($Response , 400);
    }
}
