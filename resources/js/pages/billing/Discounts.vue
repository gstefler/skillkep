<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import DataTable from '@/components/DataTable.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { discountedPrice, firstError, formatForint } from '@/lib/billing';
import { dashboard } from '@/routes';
import { index } from '@/routes/billing/pricing';
import { edit, update } from '@/routes/billing/pricing/discounts';

const props = defineProps<{
    distributor: { id: number; name: string; discount_percent: number };
    courses: {
        id: number;
        title: string;
        price_net: number | null;
        discount_percent: number | null;
    }[];
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Árak és kedvezmények', href: index() },
        { title: props.distributor.name, href: edit(props.distributor.id) },
    ],
});

// Number inputs give '' when empty.
type Amount = number | string;

const form = useForm({
    discount_percent: props.distributor.discount_percent as Amount,
    courses: props.courses.map((course) => ({
        id: course.id,
        discount_percent: (course.discount_percent ?? '') as Amount,
    })),
});

const isNumber = (value: Amount): boolean => value !== '';

/** The unit price the distributor pays with the values on the form. */
function unitPrice(row: number): number | null {
    const price = props.courses[row].price_net;
    const own = form.courses[row].discount_percent;
    const percent = Number(isNumber(own) ? own : form.discount_percent);

    return price === null ? null : discountedPrice(price, percent);
}

function save(): void {
    form.transform((data) => ({
        discount_percent: data.discount_percent,
        courses: data.courses.map((course) => ({
            id: course.id,
            discount_percent: isNumber(course.discount_percent)
                ? course.discount_percent
                : null,
        })),
    })).put(update.url(props.distributor.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`${distributor.name} kedvezményei`" />

    <PageHeader
        :title="`${distributor.name} kedvezményei`"
        description="A kedvezmény a disztribútor összes vállalkozására érvényes. A lezárt elszámolásokat nem módosítja."
    />

    <form class="grid gap-6" @submit.prevent="save">
        <div class="grid max-w-60 gap-2">
            <Label for="general-discount">Általános kedvezmény (%)</Label>
            <Input
                id="general-discount"
                v-model="form.discount_percent"
                type="number"
                min="0"
                max="100"
                step="0.01"
                required
                :aria-invalid="form.errors.discount_percent !== undefined"
            />
        </div>

        <section class="grid gap-3" aria-labelledby="course-discounts">
            <div>
                <h2 id="course-discounts" class="text-lg font-semibold">
                    Képzésenkénti kedvezmény
                </h2>
                <p class="text-sm text-muted-foreground">
                    A megadott érték az általános kedvezmény helyett érvényes,
                    nem adódik hozzá. Üresen hagyva az általános kedvezmény jár.
                </p>
            </div>
            <DataTable>
                <thead>
                    <tr>
                        <th>Képzés</th>
                        <th class="is-num">Nettó alapár/fő</th>
                        <th class="is-num">Kedvezmény (%)</th>
                        <th class="is-num">Fizetendő nettó/fő</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(course, row) in courses" :key="course.id">
                        <td class="font-medium">
                            <label :for="`discount-${course.id}`">{{
                                course.title
                            }}</label>
                        </td>
                        <td class="is-num">
                            {{ formatForint(course.price_net) }}
                        </td>
                        <td class="is-num py-2">
                            <Input
                                :id="`discount-${course.id}`"
                                v-model="form.courses[row].discount_percent"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                :placeholder="String(form.discount_percent)"
                                class="ml-auto w-28 text-right tabular-nums"
                            />
                        </td>
                        <td class="is-num font-medium">
                            {{ formatForint(unitPrice(row)) }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </section>

        <InputError
            :message="
                firstError(form.errors as Record<string, string>) ?? undefined
            "
        />
        <div class="flex gap-2">
            <Button type="submit" :disabled="form.processing"
                >Kedvezmények mentése</Button
            >
            <Button variant="outline" as-child>
                <Link :href="index()">Mégse</Link>
            </Button>
        </div>
    </form>
</template>
