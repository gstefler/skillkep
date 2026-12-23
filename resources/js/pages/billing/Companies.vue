<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import CourseRowsTable from '@/components/billing/CourseRowsTable.vue';
import ReportHeader from '@/components/billing/ReportHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import type { CompanyRow, FilterOptions, Filters } from '@/lib/billing';
import { dashboard } from '@/routes';
import { companies, index } from '@/routes/billing';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Kimutatások', href: index() },
            { title: 'Vállalkozások', href: companies() },
        ],
    },
});

defineProps<{
    filters: Filters;
    options: FilterOptions;
    billableOn: string;
    companyRows: CompanyRow[];
}>();
</script>

<template>
    <Head title="Vállalkozások elszámolása" />

    <ReportHeader
        :filters="filters"
        :options="options"
        :billable-on="billableOn"
    />

    <EmptyState
        v-if="companyRows.length === 0"
        :icon="Building2"
        title="Nincs a szűrésnek megfelelő vállalkozás"
        description="Módosítsa vagy törölje a szűrőket."
    />

    <section
        v-for="company in companyRows"
        :key="`${company.id}-${company.name}-${company.distributor}`"
        class="grid gap-3"
        :aria-label="company.name"
    >
        <div>
            <h2 class="text-lg font-semibold">{{ company.name }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ company.distributor }} · {{ company.learners }} regisztrált
                tanuló
            </p>
        </div>
        <p
            v-if="company.rows.length === 0"
            class="rounded-lg border border-border bg-card p-(--kep-card-pad) text-sm text-muted-foreground"
        >
            Ennek a vállalkozásnak még nincs képzési részvétele.
        </p>
        <CourseRowsTable v-else :rows="company.rows" :totals="company.totals" />
    </section>
</template>
