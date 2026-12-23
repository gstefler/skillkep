<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleAlert, ReceiptText } from '@lucide/vue';
import { computed } from 'vue';
import ReportHeader from '@/components/billing/ReportHeader.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatCard from '@/components/StatCard.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useRole } from '@/composables/useRole';
import { filterQuery, formatForint } from '@/lib/billing';
import type { FilterOptions, Filters, Totals } from '@/lib/billing';
import { dashboard } from '@/routes';
import { index } from '@/routes/billing';
import { index as pricing } from '@/routes/billing/pricing';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Kimutatások', href: index() },
        ],
    },
});

const props = defineProps<{
    filters: Filters;
    options: FilterOptions;
    billableOn: string;
    totals: Totals;
    companiesCount: number;
    distributorRows: {
        id: number;
        name: string;
        companies: number;
        totals: Totals;
    }[];
    courseRows: { course: string; totals: Totals }[];
}>();

const { isSuperAdmin } = useRole();

const notInvoiced = computed(() => props.totals.open + props.totals.closed);

const distributorHref = (id: number) =>
    index({
        query: filterQuery({
            ...props.filters,
            distributor: id,
            company: null,
        }),
    });
</script>

<template>
    <Head title="Elszámolási kimutatások" />

    <ReportHeader
        :filters="filters"
        :options="options"
        :billable-on="billableOn"
    />

    <Alert v-if="totals.unpriced > 0" variant="warning">
        <CircleAlert />
        <AlertDescription>
            <p>
                {{ totals.unpriced }} számlázandó tétel képzésének nincs ára,
                ezért ezek 0 Ft-tal szerepelnek az összegekben.
                <Link
                    v-if="isSuperAdmin"
                    :href="pricing()"
                    class="text-link underline"
                    >Árak megadása</Link
                >
            </p>
        </AlertDescription>
    </Alert>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
            label="Fizetendő nettó"
            :value="formatForint(totals.net)"
            :hint="`Bruttó ${formatForint(totals.gross)}`"
        />
        <StatCard
            label="Kedvezmény"
            :value="formatForint(totals.discount)"
            :hint="`Listaár ${formatForint(totals.list)}`"
        />
        <StatCard
            label="Még nem számlázott"
            :value="formatForint(notInvoiced)"
            :hint="
                totals.closed > 0
                    ? `Ebből lezárva ${formatForint(totals.closed)}`
                    : 'Nettó összeg'
            "
        />
        <StatCard
            label="Kiszámlázva"
            :value="formatForint(totals.invoiced)"
            hint="Nettó összeg"
        />
        <StatCard label="Vállalkozások" :value="companiesCount" />
        <StatCard label="Egyedi tanulók" :value="totals.learners" />
        <StatCard
            label="Képzési részvételek"
            :value="totals.participants"
            :hint="
                totals.pending > 0
                    ? `${totals.pending} még nem számlázható`
                    : undefined
            "
        />
    </div>

    <section
        v-if="isSuperAdmin"
        class="grid gap-3"
        aria-labelledby="billing-distributors"
    >
        <h2 id="billing-distributors" class="text-lg font-semibold">
            Disztribútorok
        </h2>
        <DataTable>
            <thead>
                <tr>
                    <th>Disztribútor</th>
                    <th class="is-num">Vállalkozások</th>
                    <th class="is-num">Egyedi tanulók</th>
                    <th class="is-num">Részvételek</th>
                    <th class="is-num">Listaár</th>
                    <th class="is-num">Kedvezmény</th>
                    <th class="is-num">Fizetendő nettó</th>
                    <th class="is-num">Fizetendő bruttó</th>
                    <th class="is-num">Kiszámlázva</th>
                    <th class="is-num">Még nem számlázott</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in distributorRows" :key="row.id">
                    <td class="font-medium">
                        <Link
                            :href="distributorHref(row.id)"
                            class="text-link hover:underline"
                            >{{ row.name }}</Link
                        >
                    </td>
                    <td class="is-num">{{ row.companies }}</td>
                    <td class="is-num">{{ row.totals.learners }}</td>
                    <td class="is-num">{{ row.totals.participants }}</td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.list) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.discount) }}
                    </td>
                    <td class="is-num font-medium whitespace-nowrap">
                        {{ formatForint(row.totals.net) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.gross) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.invoiced) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.open + row.totals.closed) }}
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </section>

    <section class="grid gap-3" aria-labelledby="billing-courses">
        <h2 id="billing-courses" class="text-lg font-semibold">Képzések</h2>
        <EmptyState
            v-if="courseRows.length === 0"
            :icon="ReceiptText"
            title="Nincs a szűrésnek megfelelő tétel"
            description="Egy tétel akkor keletkezik, amikor egy tanulót beiratkoztatnak egy képzésre."
        />
        <DataTable v-else>
            <thead>
                <tr>
                    <th>Képzés</th>
                    <th class="is-num">Résztvevők</th>
                    <th class="is-num">Listaár</th>
                    <th class="is-num">Kedvezmény</th>
                    <th class="is-num">Fizetendő nettó</th>
                    <th class="is-num">Fizetendő bruttó</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in courseRows" :key="row.course">
                    <td class="font-medium">{{ row.course }}</td>
                    <td class="is-num">{{ row.totals.participants }}</td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.list) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.discount) }}
                    </td>
                    <td class="is-num font-medium whitespace-nowrap">
                        {{ formatForint(row.totals.net) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(row.totals.gross) }}
                    </td>
                </tr>
                <tr class="font-semibold">
                    <td>Összesen</td>
                    <td class="is-num">{{ totals.participants }}</td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(totals.list) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(totals.discount) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(totals.net) }}
                    </td>
                    <td class="is-num whitespace-nowrap">
                        {{ formatForint(totals.gross) }}
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </section>
</template>
