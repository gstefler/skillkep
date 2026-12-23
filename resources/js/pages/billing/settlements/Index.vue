<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Lock, ReceiptText } from '@lucide/vue';
import BillingStatusBadge from '@/components/billing/BillingStatusBadge.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useRole } from '@/composables/useRole';
import { formatForint } from '@/lib/billing';
import type { BillingStatus, Paginated } from '@/lib/billing';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/billing/settlements';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Elszámolások', href: index() },
        ],
    },
});

defineProps<{
    settlements: Paginated<{
        id: number;
        number: string;
        distributor: string;
        period: string;
        closed_at: string;
        invoice_number: string | null;
        invoiced_on: string | null;
        status: BillingStatus;
        status_label: string;
        items_count: number;
        net: number;
    }>;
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
</script>

<template>
    <Head title="Elszámolások" />

    <PageHeader
        title="Elszámolások"
        description="Egy elszámolás egy disztribútor lezárt időszaka, és egy számla alapja."
        :meta="`${settlements.total} elszámolás`"
    >
        <template v-if="isSuperAdmin" #actions>
            <Button as-child>
                <Link :href="create()"><Lock /> Időszak lezárása</Link>
            </Button>
        </template>
    </PageHeader>

    <div v-if="isSuperAdmin" class="grid max-w-xs gap-2">
        <Label for="settlement-distributor">Disztribútor</Label>
        <NativeSelect
            id="settlement-distributor"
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
        v-if="settlements.data.length === 0"
        :icon="ReceiptText"
        title="Még nincs lezárt elszámolás"
        :description="
            isSuperAdmin
                ? 'Válasszon disztribútort és időszakot, ellenőrizze az összesítőt, majd zárja le.'
                : 'Itt jelennek meg az üzemeltető által lezárt időszakok.'
        "
    />

    <div v-else class="grid gap-2">
        <DataTable>
            <thead>
                <tr>
                    <th>Elszámolás</th>
                    <th v-if="isSuperAdmin">Disztribútor</th>
                    <th>Időszak</th>
                    <th class="is-num">Tételek</th>
                    <th class="is-num">Fizetendő nettó</th>
                    <th>Lezárva</th>
                    <th>Számla</th>
                    <th>Státusz</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="settlement in settlements.data" :key="settlement.id">
                    <td class="font-medium whitespace-nowrap">
                        <Link
                            :href="show(settlement.id)"
                            class="font-mono text-link hover:underline"
                            >{{ settlement.number }}</Link
                        >
                    </td>
                    <td v-if="isSuperAdmin">{{ settlement.distributor }}</td>
                    <td class="whitespace-nowrap tabular-nums">
                        {{ settlement.period }}
                    </td>
                    <td class="is-num">{{ settlement.items_count }}</td>
                    <td class="is-num font-medium whitespace-nowrap">
                        {{ formatForint(settlement.net) }}
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        {{ settlement.closed_at }}
                    </td>
                    <td class="font-mono text-xs">
                        {{ settlement.invoice_number ?? '–' }}
                    </td>
                    <td>
                        <BillingStatusBadge
                            :status="settlement.status"
                            :label="settlement.status_label"
                        />
                    </td>
                </tr>
            </tbody>
        </DataTable>
        <PaginationLinks
            :links="settlements.links"
            :from="settlements.from"
            :to="settlements.to"
            :total="settlements.total"
        />
    </div>
</template>
