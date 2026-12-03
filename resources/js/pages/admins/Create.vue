<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRole } from '@/composables/useRole';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/admins';
import { create as createCompany } from '@/routes/companies';
import { create as createDistributor } from '@/routes/distributors';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Adminisztrátorok', href: index() },
            { title: 'Adminisztrátor felvétele', href: create() },
        ],
    },
});

type Option = { id: number; name: string };
type AdminRole = 'company_admin' | 'distributor_admin';

// A company admin goes to one of the companies the user manages. A
// distributor admin goes to the distributor a superadmin picks; a
// distributor admin can only add colleagues to the own distributor.
const props = defineProps<{
    roles: { value: AdminRole; label: string }[];
    selectedRole: AdminRole;
    companies: Option[];
    selectedCompanyId: number | null;
    distributors: Option[];
    ownDistributor: string | null;
    selectedDistributorId: number | null;
}>();

const { isSuperAdmin } = useRole();
const role = ref<AdminRole>(props.selectedRole);

const roleHints: Record<AdminRole, string> = {
    company_admin:
        'A cég tanulóit veszi fel, és kijelöli, ki melyik kurzust végezheti el.',
    distributor_admin:
        'Cégeket vesz fel, kezeli azok adminisztrátorait és tanulóit, és a kínálat kurzusait továbbadja nekik.',
};

const missingOrganisation = computed(() =>
    role.value === 'company_admin'
        ? props.companies.length === 0
        : isSuperAdmin.value && props.distributors.length === 0,
);
</script>

<template>
    <Head title="Adminisztrátor felvétele" />

    <PageHeader
        title="Adminisztrátor felvétele"
        description="Az új adminisztrátor ideiglenes jelszót kap e-mailben."
    />

    <Form
        v-bind="store.form()"
        v-slot="{ errors, processing }"
        class="grid max-w-xl gap-5"
    >
        <fieldset class="grid gap-2">
            <legend class="mb-2 text-sm font-medium">Szerepkör</legend>
            <label
                v-for="option in roles"
                :key="option.value"
                class="kep-check min-h-11 items-start"
            >
                <input
                    v-model="role"
                    type="radio"
                    name="role"
                    :value="option.value"
                />
                <span>
                    {{ option.label }}
                    <span class="block text-xs text-muted-foreground">{{
                        roleHints[option.value]
                    }}</span>
                </span>
            </label>
            <InputError :message="errors.role" />
        </fieldset>

        <EmptyState
            v-if="missingOrganisation"
            :icon="Building2"
            :title="
                role === 'company_admin'
                    ? 'Előbb vegyen fel egy céget'
                    : 'Előbb vegyen fel egy disztribútort'
            "
            :description="
                role === 'company_admin'
                    ? 'A cégadminisztrátor mindig egy céghez tartozik.'
                    : 'A disztribútor-adminisztrátor mindig egy disztribútorhoz tartozik.'
            "
        >
            <Button as-child>
                <Link
                    :href="
                        role === 'company_admin'
                            ? createCompany()
                            : createDistributor()
                    "
                    >{{
                        role === 'company_admin'
                            ? 'Cég felvétele'
                            : 'Disztribútor felvétele'
                    }}</Link
                >
            </Button>
        </EmptyState>

        <template v-else>
            <div class="grid gap-2">
                <Label for="name">Név</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    autocomplete="off"
                    placeholder="Családnév Keresztnév"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">E-mail-cím</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="off"
                    placeholder="nev@ceg.hu"
                />
                <InputError :message="errors.email" />
            </div>

            <div v-if="role === 'company_admin'" class="grid gap-2">
                <Label for="company_id">Cég</Label>
                <NativeSelect
                    id="company_id"
                    name="company_id"
                    required
                    :model-value="selectedCompanyId ?? ''"
                    :aria-invalid="errors.company_id ? 'true' : undefined"
                >
                    <option value="" disabled>Válasszon céget</option>
                    <option
                        v-for="company in companies"
                        :key="company.id"
                        :value="company.id"
                    >
                        {{ company.name }}
                    </option>
                </NativeSelect>
                <InputError :message="errors.company_id" />
            </div>

            <div v-else-if="isSuperAdmin" class="grid gap-2">
                <Label for="distributor_id">Disztribútor</Label>
                <NativeSelect
                    id="distributor_id"
                    name="distributor_id"
                    required
                    :model-value="selectedDistributorId ?? ''"
                    :aria-invalid="errors.distributor_id ? 'true' : undefined"
                >
                    <option value="" disabled>Válasszon disztribútort</option>
                    <option
                        v-for="distributor in distributors"
                        :key="distributor.id"
                        :value="distributor.id"
                    >
                        {{ distributor.name }}
                    </option>
                </NativeSelect>
                <InputError :message="errors.distributor_id" />
            </div>

            <div v-else class="grid gap-1">
                <span class="text-sm font-medium">Disztribútor</span>
                <span class="text-sm text-muted-foreground">{{
                    ownDistributor ?? 'Nincs disztribútorhoz rendelve'
                }}</span>
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="processing"
                    >Adminisztrátor felvétele</Button
                >
                <Button variant="outline" as-child>
                    <Link :href="index()">Mégse</Link>
                </Button>
            </div>
        </template>
    </Form>
</template>
