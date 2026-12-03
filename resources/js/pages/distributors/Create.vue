<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import OrganisationForm from '@/components/OrganisationForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/distributors';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Disztribútorok', href: index() },
            { title: 'Disztribútor felvétele', href: create() },
        ],
    },
});
</script>

<template>
    <Head title="Disztribútor felvétele" />

    <PageHeader
        title="Disztribútor felvétele"
        description="A disztribútor adminisztrátorai saját cégeket vesznek fel, és a kínálatukba tett kurzusokat adják tovább nekik."
    />

    <OrganisationForm
        :form="store.form()"
        name-label="Disztribútor neve"
        submit-label="Disztribútor felvétele"
        :cancel-href="index().url"
    />
</template>
