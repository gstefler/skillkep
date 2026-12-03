<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Network, Plus } from '@lucide/vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create, destroy, edit, index, show } from '@/routes/distributors';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Disztribútorok', href: index() },
        ],
    },
});

type Distributor = {
    id: number;
    name: string;
    email: string;
    vat_id: string | null;
    phone: string | null;
    companies_count: number;
    admins_count: number;
    courses_count: number;
};

defineProps<{
    distributors: {
        data: Distributor[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
}>();
</script>

<template>
    <Head title="Disztribútorok" />

    <PageHeader
        title="Disztribútorok"
        description="A disztribútorok saját cégeket kezelnek, és csak a kínálatukba tett kurzusokat adhatják tovább."
        :meta="`${distributors.total} disztribútor`"
    >
        <template #actions>
            <Button as-child>
                <Link :href="create()"><Plus /> Disztribútor felvétele</Link>
            </Button>
        </template>
    </PageHeader>

    <EmptyState
        v-if="distributors.data.length === 0"
        :icon="Network"
        title="Még nincs felvett disztribútor"
        description="Minden cég egy disztribútorhoz tartozik, ezért előbb disztribútort kell felvenni."
    >
        <Button as-child>
            <Link :href="create()">Disztribútor felvétele</Link>
        </Button>
    </EmptyState>

    <div v-else class="grid gap-2">
        <DataTable>
            <thead>
                <tr>
                    <th>Disztribútor</th>
                    <th>E-mail-cím</th>
                    <th>Adószám</th>
                    <th class="is-num">Cégek</th>
                    <th class="is-num">Adminisztrátorok</th>
                    <th class="is-num">Kurzusok</th>
                    <th><span class="sr-only">Műveletek</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="distributor in distributors.data"
                    :key="distributor.id"
                >
                    <td class="font-medium">
                        <Link
                            :href="show(distributor.id)"
                            class="text-link hover:underline"
                            >{{ distributor.name }}</Link
                        >
                    </td>
                    <td>{{ distributor.email }}</td>
                    <td class="font-mono text-xs">
                        {{ distributor.vat_id ?? '–' }}
                    </td>
                    <td class="is-num">{{ distributor.companies_count }}</td>
                    <td class="is-num">{{ distributor.admins_count }}</td>
                    <td class="is-num">{{ distributor.courses_count }}</td>
                    <td>
                        <div class="flex justify-end gap-1">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="edit(distributor.id)"
                                    >Szerkesztés</Link
                                >
                            </Button>
                            <ConfirmAction
                                :title="`${distributor.name} törlése`"
                                description="Csak olyan disztribútor törölhető, amelyhez már nem tartozik cég és adminisztrátor."
                                confirm-label="Disztribútor törlése"
                                :action="destroy(distributor.id)"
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
            :links="distributors.links"
            :from="distributors.from"
            :to="distributors.to"
            :total="distributors.total"
        />
    </div>
</template>
