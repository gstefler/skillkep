<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CompanyLoginFields from '@/components/CompanyLoginFields.vue';
import CompanyTestField from '@/components/CompanyTestField.vue';
import OrganisationForm from '@/components/OrganisationForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/companies';
import type { LoginMethod } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Irányítópult', href: dashboard() },
            { title: 'Cégek', href: index() },
            { title: 'Cég felvétele', href: create() },
        ],
    },
});

// Only a superadmin gets distributors to choose from; a distributor admin's
// companies always join the own distributor.
defineProps<{
    distributors: { id: number; name: string }[];
    selectedDistributorId: number | null;
    loginMethods: { value: LoginMethod; label: string; available: boolean }[];
    domain: string;
}>();
</script>

<template>
    <Head title="Cég felvétele" />

    <PageHeader
        title="Cég felvétele"
        description="A cég létrehozása után tanulókat és adminisztrátorokat rendelhet hozzá."
    />

    <OrganisationForm
        :form="store.form()"
        :distributors="distributors"
        :selected-distributor-id="selectedDistributorId"
        submit-label="Cég felvétele"
        :cancel-href="index().url"
    >
        <template #extra="{ errors }">
            <CompanyLoginFields
                :errors="errors"
                :domain="domain"
                :login-methods="loginMethods"
            />
            <CompanyTestField :errors="errors" />
        </template>
    </OrganisationForm>
</template>
