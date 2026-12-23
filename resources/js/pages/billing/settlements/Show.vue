<script setup lang="ts">
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { LockOpen } from '@lucide/vue';
import BillingStatusBadge from '@/components/billing/BillingStatusBadge.vue';
import CourseRowsTable from '@/components/billing/CourseRowsTable.vue';
import ExportButtons from '@/components/billing/ExportButtons.vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import DataTable from '@/components/DataTable.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRole } from '@/composables/useRole';
import { formatForint } from '@/lib/billing';
import type {
    BillingStatus,
    CompanyRow,
    CourseRow,
    Totals,
} from '@/lib/billing';
import { dashboard } from '@/routes';
import {
    destroy,
    exportMethod,
    index,
    invoice,
    show,
} from '@/routes/billing/settlements';

const props = defineProps<{
    settlement: {
        id: number;
        number: string;
        distributor: string;
        vat_id: string | null;
        period: string;
        billable_on: string;
        vat_percent: number;
        closed_at: string;
        closed_by: string | null;
        invoice_number: string | null;
        invoiced_on: string | null;
        invoiced_on_value: string | null;
        status: BillingStatus;
        status_label: string;
    };
    rows: CourseRow[];
    totals: Totals;
    companies: CompanyRow[];
    items: {
        id: number;
        learner: string;
        company: string;
        course: string;
        date: string;
        net: number;
    }[];
    today: string;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Elszámolások', href: index() },
        { title: props.settlement.number, href: show(props.settlement.id) },
    ],
});

const { isSuperAdmin } = useRole();

const form = useForm({
    invoice_number: props.settlement.invoice_number ?? '',
    invoiced_on: props.settlement.invoiced_on_value ?? props.today,
});

const details = [
    { label: 'Adószám', value: props.settlement.vat_id },
    { label: 'Számlázás alapja', value: props.settlement.billable_on },
    {
        label: 'Lezárva',
        value: [props.settlement.closed_at, props.settlement.closed_by]
            .filter(Boolean)
            .join(' · '),
    },
    { label: 'Áfakulcs', value: `${props.settlement.vat_percent}\u00a0%` },
];
</script>

<template>
    <Head :title="settlement.number" />

    <PageHeader
        :title="settlement.number"
        :description="`${settlement.distributor} · ${settlement.period}`"
    >
        <template #actions>
            <BillingStatusBadge
                :status="settlement.status"
                :label="settlement.status_label"
            />
            <ExportButtons
                :xlsx="
                    exportMethod.url({
                        settlement: settlement.id,
                        format: 'xlsx',
                    })
                "
                :pdf="
                    exportMethod.url({
                        settlement: settlement.id,
                        format: 'pdf',
                    })
                "
            />
        </template>
    </PageHeader>

    <section
        class="grid gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
        aria-label="Az elszámolás adatai"
    >
        <dl class="grid gap-4 text-sm sm:grid-cols-3">
            <div v-for="item in details" :key="item.label" class="grid gap-1">
                <dt class="text-xs font-medium text-subtle">
                    {{ item.label }}
                </dt>
                <dd>{{ item.value || '–' }}</dd>
            </div>
            <div class="grid gap-1">
                <dt class="text-xs font-medium text-subtle">Számla</dt>
                <dd>
                    <template v-if="settlement.invoice_number"
                        ><span class="font-mono">{{
                            settlement.invoice_number
                        }}</span>
                        · {{ settlement.invoiced_on }}</template
                    ><template v-else>Még nincs kiállítva</template>
                </dd>
            </div>
        </dl>

        <form
            v-if="isSuperAdmin"
            class="flex flex-wrap items-start gap-4 border-t border-border pt-5"
            @submit.prevent="
                form.put(invoice.url(settlement.id), { preserveScroll: true })
            "
        >
            <div class="grid gap-2">
                <Label for="invoice-number">Számlaszám</Label>
                <Input
                    id="invoice-number"
                    v-model="form.invoice_number"
                    required
                    maxlength="100"
                    :aria-invalid="form.errors.invoice_number !== undefined"
                />
                <InputError :message="form.errors.invoice_number" />
            </div>
            <div class="grid gap-2">
                <Label for="invoiced-on">Számla kelte</Label>
                <Input
                    id="invoiced-on"
                    v-model="form.invoiced_on"
                    type="date"
                    required
                    :aria-invalid="form.errors.invoiced_on !== undefined"
                />
                <InputError :message="form.errors.invoiced_on" />
            </div>
            <div class="flex gap-2 self-end">
                <Button type="submit" :disabled="form.processing">{{
                    settlement.status === 'invoiced'
                        ? 'Számlaadatok javítása'
                        : 'Számla rögzítése'
                }}</Button>
                <ConfirmAction
                    v-if="settlement.status !== 'invoiced'"
                    :title="`${settlement.number} újranyitása`"
                    description="Az elszámolás megszűnik, a tételei ismét számlázandók lesznek, az akkor érvényes árakkal és kedvezményekkel."
                    confirm-label="Elszámolás újranyitása"
                    :action="destroy(settlement.id)"
                >
                    <Button type="button" variant="outline"
                        ><LockOpen /> Újranyitás</Button
                    >
                </ConfirmAction>
            </div>
        </form>
    </section>

    <section class="grid gap-3" aria-labelledby="settlement-summary">
        <h2 id="settlement-summary" class="text-lg font-semibold">
            Számlázási összesítő
        </h2>
        <CourseRowsTable :rows="rows" :totals="totals" invoice />
    </section>

    <section class="grid gap-4" aria-labelledby="settlement-companies">
        <h2 id="settlement-companies" class="text-lg font-semibold">
            Vállalkozásonkénti bontás
        </h2>
        <div
            v-for="company in companies"
            :key="`${company.id}-${company.name}`"
            class="grid gap-2"
        >
            <h3 class="text-sm font-semibold">{{ company.name }}</h3>
            <CourseRowsTable
                :rows="company.rows"
                :totals="company.totals"
                invoice
            />
        </div>
    </section>

    <section class="grid gap-3" aria-labelledby="settlement-items">
        <h2 id="settlement-items" class="text-lg font-semibold">
            Tételek
            <span class="text-sm font-normal text-subtle tabular-nums"
                >({{ items.length }})</span
            >
        </h2>
        <DataTable>
            <thead>
                <tr>
                    <th>Tanuló</th>
                    <th>Vállalkozás</th>
                    <th>Képzés</th>
                    <th>Dátum</th>
                    <th class="is-num">Fizetendő nettó</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in items" :key="item.id">
                    <td class="font-medium">{{ item.learner }}</td>
                    <td>{{ item.company }}</td>
                    <td>{{ item.course }}</td>
                    <td class="tabular-nums">{{ item.date }}</td>
                    <td class="is-num">{{ formatForint(item.net) }}</td>
                </tr>
            </tbody>
        </DataTable>
    </section>
</template>
