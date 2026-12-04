<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authentication is outside the scope of this assessment.
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Soft deleted customers keep their email reserved.
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('customers', 'email')],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()\-]{6,19}$/'],
        ];
    }
}
