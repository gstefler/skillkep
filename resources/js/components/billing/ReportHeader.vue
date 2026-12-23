<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import ExportButtons from '@/components/billing/ExportButtons.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { filterQuery } from '@/lib/billing';
import type { FilterOptions, Filters } from '@/lib/billing';
import { companies, exportMethod, index, items } from '@/routes/billing';

// Heading, view switch and filters shared by the three billing reports. The
// filters live in the URL, so they carry over between views and exports.
const props = defineProps<{
    filters: Filters;
    options: FilterOptions;
    billableOn: string;
}>();

const { isCurrentUrl, currentUrl } = useCurrentUrl();

const query = computed(() => filterQuery(props.filters));
const views = [
    { label: 'Összesítő', route: index },
    { label: 'Vállalkozások', route: companies },
    { label: 'Tételek', route: items },
];

function apply(changes: Partial<Filters>): void {
    router.get(
        currentUrl.value,
        filterQuery({ ...props.filters, ...changes }),
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

const id = (value: unknown): number | null => Number(value) || null;
</script>

<template>
    <PageHeader
        title="Elszámolási kimutatások"
        :description="`Az árak nettó összegek, ahol nincs jelölve bruttó. A számlázás alapja: ${billableOn.toLowerCase()}.`"
    >
        <template #actions>
            <ExportButtons
                :xlsx="exportMethod.url('xlsx', { query })"
                :pdf="exportMethod.url('pdf', { query })"
            />
        </template>
    </PageHeader>

    <nav
        class="flex gap-5 overflow-x-auto border-b border-border"
        aria-label="Kimutatás nézete"
    >
        <Link
            v-for="view in views"
            :key="view.label"
            :href="view.route({ query })"
            :aria-current="isCurrentUrl(view.route()) ? 'page' : undefined"
            class="-mb-px border-b-2 border-transparent py-3 text-sm font-medium whitespace-nowrap text-subtle hover:text-foreground aria-[current=page]:border-primary aria-[current=page]:text-foreground"
            >{{ view.label }}</Link
        >
    </nav>

    <section
        class="grid gap-4 rounded-lg border border-border bg-card p-(--kep-card-pad) sm:grid-cols-2 lg:grid-cols-3"
        aria-label="Szűrők"
    >
        <div v-if="options.distributors.length > 0" class="grid gap-2">
            <Label for="filter-distributor">Disztribútor</Label>
            <NativeSelect
                id="filter-distributor"
                :model-value="filters.distributor ?? ''"
                @update:model-value="
                    apply({ distributor: id($event), company: null })
                "
            >
                <option value="">Összes disztribútor</option>
                <option
                    v-for="option in options.distributors"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.name }}
                </option>
            </NativeSelect>
        </div>
        <div class="grid gap-2">
            <Label for="filter-company">Vállalkozás</Label>
            <NativeSelect
                id="filter-company"
                :model-value="filters.company ?? ''"
                @update:model-value="apply({ company: id($event) })"
            >
                <option value="">Összes vállalkozás</option>
                <option
                    v-for="option in options.companies"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.name }}
                </option>
            </NativeSelect>
        </div>
        <div class="grid gap-2">
            <Label for="filter-course">Képzés</Label>
            <NativeSelect
                id="filter-course"
                :model-value="filters.course ?? ''"
                @update:model-value="apply({ course: id($event) })"
            >
                <option value="">Összes képzés</option>
                <option
                    v-for="option in options.courses"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.title }}
                </option>
            </NativeSelect>
        </div>
        <div class="grid gap-2">
            <Label for="filter-from">Időszak kezdete</Label>
            <Input
                id="filter-from"
                type="date"
                :model-value="filters.from ?? ''"
                :max="filters.to ?? undefined"
                @change="
                    apply({
                        from: ($event.target as HTMLInputElement).value || null,
                    })
                "
            />
        </div>
        <div class="grid gap-2">
            <Label for="filter-to">Időszak vége</Label>
            <Input
                id="filter-to"
                type="date"
                :model-value="filters.to ?? ''"
                :min="filters.from ?? undefined"
                @change="
                    apply({
                        to: ($event.target as HTMLInputElement).value || null,
                    })
                "
            />
        </div>
        <div class="grid gap-2">
            <Label for="filter-status">Számlázási státusz</Label>
            <NativeSelect
                id="filter-status"
                :model-value="filters.status ?? ''"
                @update:model-value="
                    apply({ status: ($event || null) as Filters['status'] })
                "
            >
                <option value="">Összes státusz</option>
                <option
                    v-for="option in options.statuses"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </NativeSelect>
        </div>
        <div
            v-if="Object.keys(query).length > 0"
            class="sm:col-span-2 lg:col-span-3"
        >
            <Button variant="ghost" size="sm" as-child>
                <Link :href="currentUrl">Szűrők törlése</Link>
            </Button>
        </div>
    </section>
</template>
