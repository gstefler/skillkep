<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ReceiptText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BillingStatusBadge from '@/components/billing/BillingStatusBadge.vue';
import ReportHeader from '@/components/billing/ReportHeader.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { useRole } from '@/composables/useRole';
import { firstError, formatForint, formatPercent } from '@/lib/billing';
import type {
    BillingStatus,
    FilterOptions,
    Filters,
    Paginated,
} from '@/lib/billing';
import { dashboard } from '@/routes';
import { index, items as itemsRoute } from '@/routes/billing';
import { exclude, restore } from '@/routes/billing/items';
import { show as showSettlement } from '@/routes/billing/settlements';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Kimutatások', href: index() },
            { title: 'Tételek', href: itemsRoute() },
        ],
    },
});

type Item = {
    id: number;
    learner: string;
    email: string;
    learner_deleted: boolean;
    company: string;
    distributor: string;
    course: string;
    date: string;
    training: string;
    training_label: string;
    list_price: number | null;
    discount_percent: number | null;
    unit_price: number | null;
    status: BillingStatus;
    status_label: string;
    exclusion_reason: string | null;
    settlement: { id: number; number: string } | null;
};

const props = defineProps<{
    filters: Filters;
    options: FilterOptions;
    billableOn: string;
    items: Paginated<Item>;
}>();

const { isSuperAdmin } = useRole();

// Settled items are final, so they cannot be selected.
const selectable = computed(() =>
    props.items.data.filter((item) => item.settlement === null),
);
const selected = ref<number[]>([]);
watch(
    () => props.items.data,
    () => (selected.value = []),
);

const selectedItems = computed(() =>
    props.items.data.filter((item) => selected.value.includes(item.id)),
);
const toExclude = computed(() =>
    selectedItems.value.filter((item) => item.status !== 'excluded'),
);
const toRestore = computed(() =>
    selectedItems.value.filter((item) => item.status === 'excluded'),
);

const allState = computed<boolean | 'indeterminate'>(() => {
    if (selected.value.length === 0) {
        return false;
    }

    return selected.value.length === selectable.value.length
        ? true
        : 'indeterminate';
});

function toggleAll(): void {
    selected.value =
        allState.value === true ? [] : selectable.value.map((item) => item.id);
}

function toggle(id: number): void {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((other) => other !== id)
        : [...selected.value, id];
}

const dialogOpen = ref(false);
const reason = ref('');
const error = ref<string | null>(null);
const processing = ref(false);

function submitExclusion(): void {
    error.value = null;
    router.post(
        exclude.url(),
        {
            item_ids: toExclude.value.map((item) => item.id),
            reason: reason.value,
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (errors) => (error.value = firstError(errors)),
            onSuccess: () => {
                dialogOpen.value = false;
                reason.value = '';
            },
        },
    );
}

function submitRestore(): void {
    router.post(
        restore.url(),
        { item_ids: toRestore.value.map((item) => item.id) },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Head title="Elszámolási tételek" />

    <ReportHeader
        :filters="filters"
        :options="options"
        :billable-on="billableOn"
    />

    <EmptyState
        v-if="items.data.length === 0"
        :icon="ReceiptText"
        title="Nincs a szűrésnek megfelelő tétel"
        description="Egy tétel akkor keletkezik, amikor egy tanulót beiratkoztatnak egy képzésre."
    />

    <div v-else class="grid gap-2">
        <div
            v-if="isSuperAdmin"
            class="flex min-h-10 flex-wrap items-center gap-3"
        >
            <span class="text-sm text-muted-foreground" aria-live="polite">{{
                selected.length === 0
                    ? 'Jelöljön ki tételeket a kizáráshoz vagy a visszavételhez.'
                    : `${selected.length} tétel kijelölve`
            }}</span>
            <Button
                v-if="toExclude.length > 0"
                variant="outline"
                size="sm"
                @click="dialogOpen = true"
                >Kizárás a számlázásból ({{ toExclude.length }})</Button
            >
            <Button
                v-if="toRestore.length > 0"
                variant="outline"
                size="sm"
                :disabled="processing"
                @click="submitRestore"
                >Visszavétel a számlázásba ({{ toRestore.length }})</Button
            >
        </div>

        <DataTable>
            <thead>
                <tr>
                    <th v-if="isSuperAdmin">
                        <Checkbox
                            :model-value="allState"
                            :disabled="selectable.length === 0"
                            aria-label="Az oldal összes módosítható tételének kijelölése"
                            @update:model-value="toggleAll"
                        />
                    </th>
                    <th>Tanuló</th>
                    <th>Vállalkozás</th>
                    <th>Képzés</th>
                    <th>Dátum</th>
                    <th class="is-num">Fizetendő nettó</th>
                    <th>Számlázási státusz</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="item in items.data"
                    :key="item.id"
                    :aria-selected="
                        isSuperAdmin ? selected.includes(item.id) : undefined
                    "
                >
                    <td v-if="isSuperAdmin">
                        <Checkbox
                            :model-value="selected.includes(item.id)"
                            :disabled="item.settlement !== null"
                            :aria-label="`${item.learner}, ${item.course} kijelölése`"
                            @update:model-value="toggle(item.id)"
                        />
                    </td>
                    <td class="py-2">
                        <div class="font-medium">{{ item.learner }}</div>
                        <div class="text-xs text-subtle">
                            {{ item.email
                            }}<template v-if="item.learner_deleted">
                                · törölt fiók</template
                            >
                        </div>
                    </td>
                    <td class="py-2">
                        {{ item.company }}
                        <div v-if="isSuperAdmin" class="text-xs text-subtle">
                            {{ item.distributor }}
                        </div>
                    </td>
                    <td class="py-2">
                        {{ item.course }}
                        <div class="text-xs text-subtle">
                            {{ item.training_label }}
                        </div>
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        {{ item.date }}
                    </td>
                    <td class="is-num py-2 whitespace-nowrap">
                        <span
                            v-if="item.list_price === null"
                            class="text-warning"
                            >Nincs ár</span
                        >
                        <template v-else>
                            <span class="font-medium">{{
                                item.status === 'excluded'
                                    ? '–'
                                    : formatForint(item.unit_price)
                            }}</span>
                            <div class="text-xs text-subtle">
                                Listaár {{ formatForint(item.list_price) }}, −{{
                                    formatPercent(item.discount_percent)
                                }}
                            </div>
                        </template>
                    </td>
                    <td class="py-2">
                        <BillingStatusBadge
                            :status="item.status"
                            :label="item.status_label"
                        />
                        <div v-if="item.settlement" class="mt-1 text-xs">
                            <Link
                                :href="showSettlement(item.settlement.id)"
                                class="font-mono text-link hover:underline"
                                >{{ item.settlement.number }}</Link
                            >
                        </div>
                        <div
                            v-if="item.exclusion_reason"
                            class="mt-1 text-xs text-subtle"
                        >
                            {{ item.exclusion_reason }}
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
        <PaginationLinks
            :links="items.links"
            :from="items.from"
            :to="items.to"
            :total="items.total"
        />
    </div>

    <Dialog v-model:open="dialogOpen">
        <DialogContent>
            <form class="grid gap-4" @submit.prevent="submitExclusion">
                <DialogHeader>
                    <DialogTitle
                        >{{ toExclude.length }} tétel kizárása</DialogTitle
                    >
                    <DialogDescription>
                        A kizárt tételek nem kerülnek számlázásra, de később
                        visszavehetők. A tanuló hozzáférése nem változik.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="exclusion-reason">Kizárás indoka</Label>
                    <Input
                        id="exclusion-reason"
                        v-model="reason"
                        required
                        maxlength="255"
                        placeholder="Pl. teszt felhasználó"
                        :aria-invalid="error !== null"
                    />
                    <InputError :message="error ?? undefined" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="dialogOpen = false"
                        >Mégse</Button
                    >
                    <Button type="submit" :disabled="processing"
                        >Tételek kizárása</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
