<?php

namespace App\Http\Requests\Api\V1\Admin\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class AdminCatalogBulkUploadRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
        ];
    }

    /**
     * Custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'CSV or Spreadsheet file is required.',
            'file.file' => 'The uploaded item must be a valid file.',
            'file.mimes' => 'File must be in CSV, TXT, or Excel format (.csv, .txt, .xlsx, .xls).',
            'file.max' => 'File size cannot exceed 10MB.',
        ];
    }
}
