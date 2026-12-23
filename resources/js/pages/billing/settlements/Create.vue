<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, Lock, ReceiptText } from '@lucide/vue';
import { ref } from 'vue';
import CourseRowsTable from '@/components/billing/CourseRowsTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { firstError, formatForint } from '@/lib/billing';
import type { CourseRow, Totals } from '@/lib/billing';
import { dashboard } from '@/routes';
import { index as pricing } from '@/routes/billing/pricing';
import { create, index, store } from '@/routes/billing/settlements';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Elszámolások', href: index() },
            { title: 'Időszak lezárása', href: create() },
        ],
    },
});

type Period = { distributor: number | null; from: string; to: string };

const props = defineProps<{
    distributors: { id: number; name: string }[];
    filters: Period;
    today: string;
    preview: {
        rows: CourseRow[];
        totals: Totals;
        unpriced: string[];
        /** Billable items from before the period that are not settled yet. */
        earlier: number;
    } | null;
    billableOn: string;
    vatPercent: number;
}>();

const confirming = ref(false);
const processing = ref(false);
const error = ref<string | null>(null);

function show(changes: Partial<Period>): void {
    const period = { ...props.filters, ...changes };
    error.value = null;
    router.get(
        create.url(),
        { ...period, distributor: period.distributor || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const value = (event: Event): string =>
    (event.target as HTMLInputElement).value;

function close(): void {
    router.post(
        store.url(),
        {
            distributor_id: props.filters.distributor,
            from: props.filters.from,
            to: props.filters.to,
            // The server refuses if something changed since this preview.
            expected_count: props.preview?.totals.participants,
            expected_net: props.preview?.totals.net,
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => {
                processing.value = false;
                confirming.value = false;
            },
            onError: (errors) => (error.value = firstError(errors)),
        },
    );
}
</script>

<template>
    <Head title="Időszak lezárása" />

    <PageHeader
        title="Időszak lezárása"
        :description="`Az időszakba a számlázandó tételek kerülnek. A számlázás alapja: ${billableOn.toLowerCase()}.`"
    />

    <section
        class="grid gap-4 rounded-lg border border-border bg-card p-(--kep-card-pad) sm:grid-cols-3"
        aria-label="Disztribútor és időszak"
    >
        <div class="grid gap-2">
            <Label for="close-distributor">Disztribútor</Label>
            <NativeSelect
                id="close-distributor"
                :model-value="filters.distributor ?? ''"
                @update:model-value="
                    show({ distributor: Number($event) || null })
                "
            >
                <option value="">Válasszon disztribútort</option>
                <option
                    v-for="distributor in distributors"
                    :key="distributor.id"
                    :value="distributor.id"
                >
                    {{ distributor.name }}
                </option>
            </NativeSelect>
        </div>
        <div class="grid gap-2">
            <Label for="close-from">Időszak kezdete</Label>
            <Input
                id="close-from"
                type="date"
                :model-value="filters.from"
                :max="filters.to"
                @change="show({ from: value($event) })"
            />
        </div>
        <div class="grid gap-2">
            <Label for="close-to">Időszak vége</Label>
            <Input
                id="close-to"
                type="date"
                :model-value="filters.to"
                :min="filters.from"
                :max="today"
                @change="show({ to: value($event) })"
            />
        </div>
    </section>

    <template v-if="preview">
        <Alert v-if="preview.earlier > 0" variant="info">
            <CircleAlert />
            <AlertDescription>
                Az időszak kezdete előttről {{ preview.earlier }} számlázandó
                tétel maradt lezáratlanul. Ha ezeket is számlázná, állítsa
                korábbra a kezdetet.
            </AlertDescription>
        </Alert>
        <Alert v-if="preview.unpriced.length > 0" variant="warning">
            <CircleAlert />
            <AlertDescription>
                <p>
                    Nincs ára: {{ preview.unpriced.join(', ') }}. Az időszak
                    csak az árak megadása után zárható le.
                    <Link :href="pricing()" class="text-link underline"
                        >Árak megadása</Link
                    >
                </p>
            </AlertDescription>
        </Alert>

        <EmptyState
            v-if="preview.rows.length === 0"
            :icon="ReceiptText"
            title="Ebben az időszakban nincs számlázandó tétel"
            description="Válasszon másik időszakot vagy disztribútort."
        />
        <section v-else class="grid gap-3" aria-labelledby="close-preview">
            <h2 id="close-preview" class="text-lg font-semibold">
                Számlázási összesítő
            </h2>
            <CourseRowsTable
                :rows="preview.rows"
                :totals="preview.totals"
                invoice
            />
            <InputError :message="error ?? undefined" />
            <div>
                <Button
                    :disabled="preview.unpriced.length > 0"
                    @click="confirming = true"
                    ><Lock /> Időszak lezárása</Button
                >
            </div>
        </section>

        <Dialog v-model:open="confirming">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Időszak lezárása</DialogTitle>
                    <DialogDescription>
                        {{ preview.totals.participants }} tétel záródik le,
                        összesen nettó
                        {{ formatForint(preview.totals.net) }} (bruttó
                        {{ formatForint(preview.totals.gross) }}, áfa
                        {{ vatPercent }} %). Az árak és a kedvezmények
                        rögzülnek. A lezárás a számla rögzítéséig visszavonható.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="confirming = false"
                        >Mégse</Button
                    >
                    <Button :disabled="processing" @click="close"
                        >Időszak lezárása</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </template>
    <EmptyState
        v-else
        :icon="ReceiptText"
        title="Válasszon disztribútort és időszakot"
        description="Lezárás előtt itt ellenőrizheti a számlázandó tételeket."
    />
</template>
