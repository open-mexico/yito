<?php

namespace App\Http\Requests;

use App\Enums\TreeStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateTreeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'specie' => ['sometimes', 'nullable', 'string', 'max:255'],
            'trunk_width' => ['sometimes', 'integer', 'min:1'],
            'height' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', new Enum(TreeStatus::class)],
            'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
        ];
    }
}
