<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, FlaskConical, Plus } from '@lucide/vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { useRole } from '@/composables/useRole';
import { create, destroy, edit, index, show } from '@/routes/companies';
import { show as showDistributor } from '@/routes/distributors';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Cégek', href: index() },
        ],
    },
});

type Company = {
    id: number;
    name: string;
    email: string;
    vat_id: string | null;
    phone: string | null;
    is_test: boolean;
    login_url: string;
    login_method: string;
    distributor: { id: number; name: string };
    learners_count: number;
    admins_count: number;
};

const props = defineProps<{
    companies: {
        data: Company[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    /** Filter options; superadmin only. */
    distributors: { id: number; name: string }[];
    filters: { distributor: number | null };
}>();

const { isSuperAdmin } = useRole();

function filterByDistributor(value: string | number | null | undefined): void {
    router.get(
        index.url(),
        { distributor: value || undefined },
        { preserveState: true, replace: true },
    );
}

const createHref = () =>
    create({
        query: props.filters.distributor
            ? { distributor: props.filters.distributor }
            : {},
    });
</script>

<template>
    <Head title="Cégek" />

    <PageHeader
        title="Cégek"
        description="Vegye fel a céget, majd rendeljen hozzá tanulókat és adminisztrátorokat."
        :meta="`${companies.total} cég`"
    >
        <template #actions>
            <Button as-child>
                <Link :href="createHref()"><Plus /> Cég felvétele</Link>
            </Button>
        </template>
    </PageHeader>

    <div
        v-if="isSuperAdmin && distributors.length > 0"
        class="grid max-w-xs gap-2"
    >
        <label for="distributor-filter" class="text-sm font-medium"
            >Disztribútor</label
        >
        <NativeSelect
            id="distributor-filter"
            :model-value="filters.distributor ?? ''"
            @update:model-value="filterByDistributor"
        >
            <option value="">Összes disztribútor</option>
            <option
                v-for="distributor in distributors"
                :key="distributor.id"
                :value="distributor.id"
            >
                {{ distributor.name }}
            </option>
        </NativeSelect>
    </div>

    <EmptyState
        v-if="companies.data.length === 0"
        :icon="Building2"
        title="Még nincs felvett cég"
        description="Vegye fel az első céget, utána tanulókat és adminisztrátorokat rendelhet hozzá."
    >
        <Button as-child>
            <Link :href="createHref()">Cég felvétele</Link>
        </Button>
    </EmptyState>

    <div v-else class="grid gap-2">
        <DataTable>
            <thead>
                <tr>
                    <th>Cég</th>
                    <th v-if="isSuperAdmin">Disztribútor</th>
                    <th>E-mail-cím</th>
                    <th>Adószám</th>
                    <th>Telefonszám</th>
                    <th class="is-num">Tanulók</th>
                    <th class="is-num">Adminisztrátorok</th>
                    <th><span class="sr-only">Műveletek</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="company in companies.data" :key="company.id">
                    <td class="font-medium">
                        <Link
                            :href="show(company.id)"
                            class="text-link hover:underline"
                            >{{ company.name }}</Link
                        >
                        <Badge
                            v-if="company.is_test"
                            variant="info"
                            class="ml-2"
                            ><FlaskConical /> Teszt cég</Badge
                        >
                        <div class="font-mono text-xs font-normal text-subtle">
                            {{ company.login_url }} · {{ company.login_method }}
                        </div>
                    </td>
                    <td v-if="isSuperAdmin">
                        <Link
                            :href="showDistributor(company.distributor.id)"
                            class="text-link hover:underline"
                            >{{ company.distributor.name }}</Link
                        >
                    </td>
                    <td>{{ company.email }}</td>
                    <td class="font-mono text-xs">
                        {{ company.vat_id ?? '–' }}
                    </td>
                    <td>{{ company.phone ?? '–' }}</td>
                    <td class="is-num">{{ company.learners_count }}</td>
                    <td class="is-num">{{ company.admins_count }}</td>
                    <td>
                        <div class="flex justify-end gap-1">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="edit(company.id)"
                                    >Szerkesztés</Link
                                >
                            </Button>
                            <ConfirmAction
                                :title="`${company.name} törlése`"
                                description="Csak olyan cég törölhető, amelyhez már nem tartozik felhasználó."
                                confirm-label="Cég törlése"
                                :action="destroy(company.id)"
                            >
                                <Button variant="ghost" size="sm"
                                    >Törlés</Button
                                >
                            </ConfirmAction>
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
        <PaginationLinks
            :links="companies.links"
            :from="companies.from"
            :to="companies.to"
            :total="companies.total"
        />
    </div>
</template>
