<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLearnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAdminister() ?? false;
    }

    /**
     * Superadmins and distributor admins pick one of the companies they
     * manage; a company admin's learners always go to the own company, so
     * the field is ignored for them.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actor = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'company_id' => $actor->canManageCompanies()
                ? [
                    'required',
                    'integer',
                    Rule::exists('companies', 'id')->where(fn (Builder $query) => $actor->isSuperAdmin()
                        ? $query
                        : $query->where('distributor_id', $actor->distributor_id)),
                ]
                : ['exclude'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'company_id.exists' => 'Csak a saját cégeihez vehet fel tanulót.',
        ];
    }
}
