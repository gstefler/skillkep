<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import CompanyLoginFields from '@/components/CompanyLoginFields.vue';
import CompanyTestField from '@/components/CompanyTestField.vue';
import OrganisationForm from '@/components/OrganisationForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import { dashboard } from '@/routes';
import { edit, index, show, update } from '@/routes/companies';
import type { LoginMethod } from '@/types';

const props = defineProps<{
    company: {
        id: number;
        distributor_id: number;
        name: string;
        subdomain: string;
        login_method: LoginMethod;
        microsoft_tenant_id: string | null;
        google_domain: string | null;
        email: string;
        vat_id: string | null;
        phone: string | null;
        is_test: boolean;
    };
    distributors: { id: number; name: string }[];
    loginMethods: { value: LoginMethod; label: string; available: boolean }[];
    domain: string;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Cégek', href: index() },
        { title: props.company.name, href: show(props.company.id) },
        { title: 'Szerkesztés', href: edit(props.company.id) },
    ],
});
</script>

<template>
    <Head :title="`${company.name} szerkesztése`" />

    <PageHeader :title="`${company.name} szerkesztése`" />

    <OrganisationForm
        :form="update.form(company.id)"
        :organisation="company"
        :distributors="distributors"
        submit-label="Módosítások mentése"
        :cancel-href="show(company.id).url"
    >
        <template #extra="{ errors }">
            <CompanyLoginFields
                :errors="errors"
                :domain="domain"
                :login-methods="loginMethods"
                :company="company"
            />
            <CompanyTestField :errors="errors" :checked="company.is_test" />
        </template>
    </OrganisationForm>
</template>
