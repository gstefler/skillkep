<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local demo data: every account uses the password "password", and signs in
 * at its own address (ADR-0006; APP_URL=http://localhost):
 *
 *   superadmin@example.com     superadmin                                   admin.localhost
 *   distributor@example.com    distributor admin of Tudásháló Partner Kft.  partner.localhost
 *   distributor2@example.com   distributor admin of Alföldi Képzési Partner partner.localhost
 *   admin@example.com          company admin of Nagy és Társa Kft.          nagy-es-tarsa-kft.localhost
 *   test@example.com           learner of Nagy és Társa Kft.                nagy-es-tarsa-kft.localhost
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = $this->account('Kovács Gábor', 'superadmin@example.com', UserRole::SuperAdmin);

        $tudashalo = $this->distributor(['name' => 'Tudásháló Partner Kft.', 'email' => 'iroda@tudashalo.example', 'vat_id' => '11223344-2-42', 'phone' => '+36 1 555 1234']);
        $alfoldi = $this->distributor(['name' => 'Alföldi Képzési Partner Kft.', 'email' => 'info@alfoldikepzes.example', 'vat_id' => '22334455-2-06', 'phone' => '+36 62 555 678']);

        $tudashaloAdmin = $this->account('Németh Ádám', 'distributor@example.com', UserRole::DistributorAdmin, distributor: $tudashalo, creator: $superAdmin);
        $alfoldiAdmin = $this->account('Balogh Zsuzsanna', 'distributor2@example.com', UserRole::DistributorAdmin, distributor: $alfoldi, creator: $superAdmin);

        $nagy = $this->company($tudashalo, ['name' => 'Nagy és Társa Kft.', 'subdomain' => 'nagy-es-tarsa-kft', 'email' => 'iroda@nagyestarsa.example', 'vat_id' => '12345678-2-41', 'phone' => '+36 1 234 5678']);
        $budai = $this->company($tudashalo, ['name' => 'Budai Logisztika Zrt.', 'subdomain' => 'budai-logisztika-zrt', 'email' => 'info@budailogisztika.example', 'vat_id' => '23456789-2-13', 'phone' => '+36 1 345 6789']);
        $tisza = $this->company($alfoldi, ['name' => 'Tisza Élelmiszer Kft.', 'subdomain' => 'tisza-elelmiszer-kft', 'email' => 'hr@tiszaelelmiszer.example', 'vat_id' => '34567890-2-06', 'phone' => '+36 62 456 789']);

        $this->account('Szabó Katalin', 'admin@example.com', UserRole::CompanyAdmin, $nagy, $tudashaloAdmin);
        $this->account('Horváth Péter', 'admin.budai@example.com', UserRole::CompanyAdmin, $budai, $tudashaloAdmin);
        $this->account('Kelemen Ildikó', 'admin.tisza@example.com', UserRole::CompanyAdmin, $tisza, $alfoldiAdmin);

        $this->account('Teszt Tanuló', 'test@example.com', UserRole::Learner, $nagy);

        $learners = [
            [$nagy, 'Tóth Anna'], [$nagy, 'Varga Zoltán'], [$nagy, 'Kiss Éva'],
            [$budai, 'Molnár István'], [$budai, 'Farkas Judit'], [$budai, 'Papp Bence'], [$budai, 'Lakatos Mária'],
            [$tisza, 'Juhász László'], [$tisza, 'Oláh Krisztina'],
        ];

        foreach ($learners as $index => [$company, $name]) {
            $this->account($name, 'tanulo'.($index + 1).'@example.com', UserRole::Learner, $company);
        }
    }

    /** @param  array<string, string>  $data */
    private function distributor(array $data): Distributor
    {
        return Distributor::query()->firstOrCreate(['name' => $data['name']], $data);
    }

    /** @param  array<string, string>  $data */
    private function company(Distributor $distributor, array $data): Company
    {
        return Company::query()->firstOrCreate(['name' => $data['name']], [...$data, 'distributor_id' => $distributor->id]);
    }

    private function account(
        string $name,
        string $email,
        UserRole $role,
        ?Company $company = null,
        ?User $creator = null,
        ?Distributor $distributor = null,
    ): User {
        $user = User::query()->firstOrNew(['email' => $email]);

        $user->fill([
            'name' => $name,
            'password' => 'password',
            'role' => $role,
            'distributor_id' => $distributor?->id,
            'company_id' => $company?->id,
            'created_by_user_id' => $creator?->id,
        ]);
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()]);
        }
        $user->save();

        return $user;
    }
}
