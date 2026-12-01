<?php

namespace App\Http\Requests;

use App\Models\Equipment;
use App\Support\EquipmentRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Equipment::class);
    }

    public function rules(): array
    {
        return EquipmentRules::rules();
    }
}
