<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import DataTable from '@/components/DataTable.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { firstError, formatForint, formatPercent } from '@/lib/billing';
import { dashboard } from '@/routes';
import {
    index,
    prices as updatePrices,
    settings as updateSettings,
} from '@/routes/billing/pricing';
import { edit as editDiscounts } from '@/routes/billing/pricing/discounts';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Árak és kedvezmények', href: index() },
        ],
    },
});

const props = defineProps<{
    courses: {
        id: number;
        title: string;
        is_published: boolean;
        price_net: number | null;
    }[];
    distributors: {
        id: number;
        name: string;
        discount_percent: number;
        course_discounts_count: number;
    }[];
    settings: { billable_on: string; vat_percent: number };
    triggers: { value: string; label: string; description: string }[];
}>();

// Number inputs give '' when empty.
type Amount = number | string;

const priceForm = useForm({
    prices: props.courses.map((course) => ({
        id: course.id,
        price_net: (course.price_net ?? '') as Amount,
    })),
});
const settingsForm = useForm({ ...props.settings });

const isNumber = (value: Amount): boolean => value !== '';
const total = computed(() =>
    priceForm.prices.reduce((sum, row) => sum + Number(row.price_net), 0),
);

function savePrices(): void {
    priceForm
        .transform((data) => ({
            prices: data.prices.map((row) => ({
                id: row.id,
                price_net: isNumber(row.price_net) ? row.price_net : null,
            })),
        }))
        .put(updatePrices.url(), {
            preserveScroll: true,
            onSuccess: () => priceForm.defaults(),
        });
}

function saveSettings(): void {
    settingsForm.put(updateSettings.url(), {
        preserveScroll: true,
        onSuccess: () => settingsForm.defaults(),
    });
}
</script>

<template>
    <Head title="Árak és kedvezmények" />

    <PageHeader
        title="Árak és kedvezmények"
        description="A módosítás a még le nem zárt tételekre érvényes. A lezárt elszámolások nem változnak."
    />

    <form
        class="grid gap-3"
        aria-labelledby="pricing-courses"
        @submit.prevent="savePrices"
    >
        <h2 id="pricing-courses" class="text-lg font-semibold">
            Képzések alapára
        </h2>
        <DataTable>
            <thead>
                <tr>
                    <th>Képzés</th>
                    <th>Állapot</th>
                    <th class="is-num">Nettó egységár/fő (Ft)</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(course, row) in courses" :key="course.id">
                    <td class="font-medium">
                        <label :for="`price-${course.id}`">{{
                            course.title
                        }}</label>
                    </td>
                    <td>
                        <Badge
                            :variant="
                                course.is_published ? 'success' : 'secondary'
                            "
                            >{{
                                course.is_published ? 'Közzétéve' : 'Piszkozat'
                            }}</Badge
                        >
                    </td>
                    <td class="is-num py-2">
                        <Input
                            :id="`price-${course.id}`"
                            v-model="priceForm.prices[row].price_net"
                            type="number"
                            min="0"
                            step="1"
                            inputmode="numeric"
                            placeholder="Nincs ár"
                            class="ml-auto w-36 text-right tabular-nums"
                        />
                    </td>
                </tr>
                <tr class="font-semibold">
                    <td colspan="2">Összes képzés együttes ára</td>
                    <td class="is-num">{{ formatForint(total) }}</td>
                </tr>
            </tbody>
        </DataTable>
        <InputError
            :message="
                firstError(priceForm.errors as Record<string, string>) ??
                undefined
            "
        />
        <div>
            <Button type="submit" :disabled="priceForm.processing"
                >Alapárak mentése</Button
            >
        </div>
    </form>

    <section class="grid gap-3" aria-labelledby="pricing-discounts">
        <h2 id="pricing-discounts" class="text-lg font-semibold">
            Disztribútori kedvezmények
        </h2>
        <DataTable>
            <thead>
                <tr>
                    <th>Disztribútor</th>
                    <th class="is-num">Általános kedvezmény</th>
                    <th class="is-num">Egyedi kedvezményű képzések</th>
                    <th><span class="sr-only">Műveletek</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="distributor in distributors" :key="distributor.id">
                    <td class="font-medium">{{ distributor.name }}</td>
                    <td class="is-num">
                        {{ formatPercent(distributor.discount_percent) }}
                    </td>
                    <td class="is-num">
                        {{ distributor.course_discounts_count }}
                    </td>
                    <td>
                        <div class="flex justify-end">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="editDiscounts(distributor.id)"
                                    >Kedvezmények szerkesztése</Link
                                >
                            </Button>
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </section>

    <form
        class="grid gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
        aria-labelledby="pricing-settings"
        @submit.prevent="saveSettings"
    >
        <h2 id="pricing-settings" class="text-lg font-semibold">
            Elszámolási beállítások
        </h2>
        <fieldset class="grid gap-3">
            <legend class="mb-2 text-sm font-medium">
                Mikor válik számlázhatóvá egy képzési részvétel?
            </legend>
            <label
                v-for="trigger in triggers"
                :key="trigger.value"
                class="flex cursor-pointer items-start gap-3 text-sm"
            >
                <input
                    v-model="settingsForm.billable_on"
                    type="radio"
                    name="billable_on"
                    :value="trigger.value"
                    class="mt-0.5 size-4 accent-primary"
                />
                <span>
                    <span class="font-medium">{{ trigger.label }}</span>
                    <span class="block text-muted-foreground">{{
                        trigger.description
                    }}</span>
                </span>
            </label>
            <InputError :message="settingsForm.errors.billable_on" />
        </fieldset>
        <div class="grid max-w-40 gap-2">
            <Label for="vat-percent">Áfakulcs (%)</Label>
            <Input
                id="vat-percent"
                v-model="settingsForm.vat_percent"
                type="number"
                min="0"
                max="100"
                step="1"
                required
            />
            <InputError :message="settingsForm.errors.vat_percent" />
        </div>
        <div>
            <Button type="submit" :disabled="settingsForm.processing"
                >Beállítások mentése</Button
            >
        </div>
    </form>
</template>
