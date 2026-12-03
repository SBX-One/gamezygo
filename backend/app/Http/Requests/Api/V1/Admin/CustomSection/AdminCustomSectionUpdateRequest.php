<?php

namespace App\Http\Requests\Api\V1\Admin\CustomSection;

use Illuminate\Foundation\Http\FormRequest;

class AdminCustomSectionUpdateRequest extends FormRequest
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required_without_all:title,display_type,is_active', 'nullable', 'string', 'max:255'],
            'title' => ['required_without_all:name,display_type,is_active', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'display_type' => ['sometimes', 'string', 'in:manual,auto'],
        ];
    }
}
