<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company admin goes to a company the actor manages. A distributor admin
 * goes to the distributor the superadmin picks; a distributor admin can only
 * add colleagues to the own distributor, so the field is ignored for them.
 */
class StoreAdminRequest extends FormRequest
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
        $actor = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in([UserRole::CompanyAdmin->value, UserRole::DistributorAdmin->value])],
            'company_id' => [
                'exclude_unless:role,'.UserRole::CompanyAdmin->value,
                'required',
                'integer',
                Rule::exists('companies', 'id')->where(fn (Builder $query) => $actor->isSuperAdmin()
                    ? $query
                    : $query->where('distributor_id', $actor->distributor_id)),
            ],
            'distributor_id' => [
                'exclude_unless:role,'.UserRole::DistributorAdmin->value,
                $actor->isSuperAdmin() ? 'required' : 'exclude',
                'integer',
                'exists:distributors,id',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'company_id.exists' => 'Csak a saját cégeihez vehet fel adminisztrátort.',
        ];
    }
}
