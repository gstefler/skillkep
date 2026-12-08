<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

// Shared by the company and distributor create/edit pages. A company also
// gets a distributor picker when the user may choose one (superadmin), and
// its login settings through the `extra` slot.
withDefaults(
    defineProps<{
        form: { action: string; method: 'get' | 'post' };
        submitLabel: string;
        cancelHref: string;
        nameLabel?: string;
        organisation?: {
            name: string;
            email: string;
            vat_id: string | null;
            phone: string | null;
            distributor_id?: number;
        };
        distributors?: { id: number; name: string }[];
        selectedDistributorId?: number | null;
    }>(),
    { nameLabel: 'Cég neve', distributors: () => [] },
);
</script>

<template>
    <Form
        v-bind="form"
        v-slot="{ errors, processing }"
        class="grid max-w-xl gap-5"
    >
        <div v-if="distributors.length > 0" class="grid gap-2">
            <Label for="distributor_id">Disztribútor</Label>
            <NativeSelect
                id="distributor_id"
                name="distributor_id"
                required
                :model-value="
                    organisation?.distributor_id ?? selectedDistributorId ?? ''
                "
                :aria-invalid="errors.distributor_id ? 'true' : undefined"
                :aria-describedby="
                    organisation ? 'distributor_id-hint' : undefined
                "
            >
                <option value="" disabled>Válasszon disztribútort</option>
                <option
                    v-for="distributor in distributors"
                    :key="distributor.id"
                    :value="distributor.id"
                >
                    {{ distributor.name }}
                </option>
            </NativeSelect>
            <p
                v-if="organisation"
                id="distributor_id-hint"
                class="text-xs text-muted-foreground"
            >
                Másik disztribútorhoz áthelyezve a cég elveszíti azokat a
                kurzusokat, amelyek nem szerepelnek az új disztribútor
                kínálatában.
            </p>
            <InputError :message="errors.distributor_id" />
        </div>

        <div class="grid gap-2">
            <Label for="name">{{ nameLabel }}</Label>
            <Input
                id="name"
                name="name"
                required
                v-focus="distributors.length === 0"
                :default-value="organisation?.name"
                autocomplete="organization"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Kapcsolattartó e-mail-címe</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                :default-value="organisation?.email"
                placeholder="iroda@ceg.hu"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="vat_id">Adószám</Label>
                <Input
                    id="vat_id"
                    name="vat_id"
                    :default-value="organisation?.vat_id ?? ''"
                    placeholder="12345678-2-41"
                    class="font-mono"
                />
                <InputError :message="errors.vat_id" />
            </div>
            <div class="grid gap-2">
                <Label for="phone">Telefonszám</Label>
                <Input
                    id="phone"
                    type="tel"
                    name="phone"
                    :default-value="organisation?.phone ?? ''"
                    placeholder="+36 1 234 5678"
                />
                <InputError :message="errors.phone" />
            </div>
        </div>

        <slot name="extra" :errors="errors" />

        <div class="flex items-center gap-3">
            <Button type="submit" :disabled="processing">{{
                submitLabel
            }}</Button>
            <Button variant="outline" as-child>
                <Link :href="cancelHref">Mégse</Link>
            </Button>
        </div>
    </Form>
</template>
