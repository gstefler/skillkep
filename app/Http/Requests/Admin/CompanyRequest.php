<?php

namespace App\Http\Requests\Admin;

use App\Enums\LoginMethod;
use App\Models\Company;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Used for both creating and updating a company. A superadmin picks the
 * distributor; a distributor admin's companies always join the own one,
 * so the field is ignored for them. Both set the company's subdomain and
 * login method (ADR-0005, ADR-0006).
 */
class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        // An update is authorised before the input is validated.
        return $company instanceof Company
            ? $this->user()?->can('manage', $company) ?? false
            : $this->user()?->canManageCompanies() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $subdomain = Str::lower(trim((string) $this->input('subdomain')));

        // A new company without a subdomain gets one made from its name.
        if ($subdomain === '' && $this->isMethod('post')) {
            $subdomain = Str::limit(Str::slug((string) $this->input('name')), 63, '');
        }

        $this->merge([
            'subdomain' => $subdomain,
            'microsoft_tenant_id' => Str::lower(trim((string) $this->input('microsoft_tenant_id'))) ?: null,
            'google_domain' => Str::lower(trim((string) $this->input('google_domain'))) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Company|null $company */
        $company = $this->route('company');

        return [
            ...OrganisationRules::rules(),
            'distributor_id' => $this->user()->isSuperAdmin()
                ? ['required', 'integer', 'exists:distributors,id']
                : ['prohibited'],
            // It takes the company out of billing, so its distributor may not set it.
            'is_test' => $this->user()->isSuperAdmin() ? ['sometimes', 'boolean'] : ['prohibited'],
            'subdomain' => [
                'required', 'string', 'max:63',
                'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn(config('portals.reserved')),
                Rule::unique('companies', 'subdomain')->ignore($company?->id),
            ],
            'login_method' => [
                'required',
                Rule::enum(LoginMethod::class),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $method = LoginMethod::tryFrom((string) $value);
                    if ($method !== null && ! $method->isConfigured()) {
                        $fail("A(z) {$method->label()} belépés még nincs beállítva a szerveren.");
                    }
                },
            ],
            'microsoft_tenant_id' => ['exclude_unless:login_method,microsoft', 'required', 'uuid'],
            'google_domain' => [
                'exclude_unless:login_method,google', 'required', 'string', 'max:253',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::notIn(['gmail.com', 'googlemail.com']),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'subdomain' => 'belépési cím',
            'login_method' => 'belépési mód',
            'microsoft_tenant_id' => 'Microsoft-bérlőazonosító',
            'google_domain' => 'Google Workspace-domain',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'subdomain.regex' => 'A belépési cím csak kisbetűt, számot és kötőjelet tartalmazhat, és nem kezdődhet vagy végződhet kötőjellel.',
            'subdomain.not_in' => 'Ez a belépési cím foglalt, válasszon másikat.',
            'subdomain.unique' => 'Ez a belépési cím már egy másik cégé.',
            'microsoft_tenant_id.uuid' => 'A bérlőazonosító formátuma: 00000000-0000-0000-0000-000000000000.',
            'google_domain.regex' => 'Adjon meg egy domaint, például ceg.hu.',
            'google_domain.not_in' => 'Személyes Gmail-domain nem adható meg, csak a cég Google Workspace-domainje.',
        ];
    }
}
