<?php

namespace App\Http\Requests\Api\V1\Admin\Instruction;

use Illuminate\Foundation\Http\FormRequest;

class AdminInstructionStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $mergeData = [];

        if (! $this->filled('content') && $this->has('steps')) {
            $steps = $this->input('steps');
            $mergeData['content'] = is_string($steps) ? $steps : json_encode($steps);
        }

        if ($this->filled('status')) {
            $normalized = strtolower(trim((string) $this->input('status')));
            if (in_array($normalized, ['active', 'saved', 'save'], true)) {
                $mergeData['status'] = 'published';
            } else {
                $mergeData['status'] = $normalized;
            }
        }

        if (! empty($mergeData)) {
            $this->merge($mergeData);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'status' => ['nullable', 'string', 'in:draft,published'],
        ];
    }
}
