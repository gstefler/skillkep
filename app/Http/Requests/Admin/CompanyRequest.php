<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Used for both creating and updating a company. A superadmin picks the
 * distributor; a distributor admin's companies always join the own one,
 * so the field is ignored for them.
 */
class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageCompanies() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...OrganisationRules::rules(),
            'distributor_id' => $this->user()->isSuperAdmin()
                ? ['required', 'integer', 'exists:distributors,id']
                : ['prohibited'],
        ];
    }
}
