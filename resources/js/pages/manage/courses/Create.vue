<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/manage/courses';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Képzések', href: index() },
            { title: 'Kurzus létrehozása', href: create() },
        ],
    },
});
</script>

<template>
    <Head title="Kurzus létrehozása" />

    <PageHeader
        title="Kurzus létrehozása"
        description="Az új kurzus piszkozatként indul: a tanulók csak a közzététel után látják. A modulokat, tananyagokat és teszteket a következő lépésben veheti fel."
    />

    <Form
        v-bind="store.form()"
        v-slot="{ errors, processing }"
        class="grid max-w-2xl gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
    >
        <div class="grid gap-2">
            <Label for="title">Cím</Label>
            <Input
                id="title"
                name="title"
                required
                autofocus
                maxlength="255"
                placeholder="Pl. Munkavédelmi alapismeretek"
            />
            <InputError :message="errors.title" />
        </div>
        <div class="grid gap-2">
            <Label for="description">Leírás</Label>
            <textarea
                id="description"
                name="description"
                rows="4"
                maxlength="5000"
                class="kep-textarea"
                placeholder="Miről szól a kurzus, kinek ajánlott?"
            />
            <InputError :message="errors.description" />
        </div>
        <label class="kep-switch">
            <input type="checkbox" name="sequential_modules" value="1" />
            Sorrendben teljesítendő modulok (a következő modul az előző teszt
            teljesítése után nyílik meg)
        </label>
        <div>
            <Button type="submit" :disabled="processing"
                >Kurzus létrehozása</Button
            >
        </div>
    </Form>
</template>
