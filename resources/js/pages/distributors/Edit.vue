<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import OrganisationForm from '@/components/OrganisationForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import { dashboard } from '@/routes';
import { edit, index, show, update } from '@/routes/distributors';

const props = defineProps<{
    distributor: {
        id: number;
        name: string;
        email: string;
        vat_id: string | null;
        phone: string | null;
    };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Disztribútorok', href: index() },
        { title: props.distributor.name, href: show(props.distributor.id) },
        { title: 'Szerkesztés', href: edit(props.distributor.id) },
    ],
});
</script>

<template>
    <Head :title="`${distributor.name} szerkesztése`" />

    <PageHeader :title="`${distributor.name} szerkesztése`" />

    <OrganisationForm
        :form="update.form(distributor.id)"
        :organisation="distributor"
        name-label="Disztribútor neve"
        submit-label="Módosítások mentése"
        :cancel-href="show(distributor.id).url"
    />
</template>
