<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import {
    BookOpen,
    Building2,
    Pencil,
    Plus,
    ShieldCheck,
    UserPlus,
} from '@lucide/vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    create as createAdmin,
    destroy as destroyAdmin,
} from '@/routes/admins';
import {
    create as createCompany,
    show as showCompany,
} from '@/routes/companies';
import { edit, index, show } from '@/routes/distributors';
import { show as showCourse } from '@/routes/manage/courses';
import { passwordReset } from '@/routes/users';

const props = defineProps<{
    distributor: {
        id: number;
        name: string;
        email: string;
        vat_id: string | null;
        phone: string | null;
    };
    companies: {
        id: number;
        name: string;
        email: string;
        learners_count: number;
        admins_count: number;
    }[];
    admins: { id: number; name: string; email: string; created_at: string }[];
    courses: { id: number; title: string; is_published: boolean }[];
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Disztribútorok', href: index() },
        { title: props.distributor.name, href: show(props.distributor.id) },
    ],
});
</script>

<template>
    <Head :title="distributor.name" />

    <PageHeader :title="distributor.name" :description="distributor.email">
        <template #actions>
            <Button variant="outline" as-child>
                <Link :href="edit(distributor.id)"
                    ><Pencil /> Disztribútor szerkesztése</Link
                >
            </Button>
        </template>
    </PageHeader>

    <section
        class="rounded-lg border border-border bg-card p-(--kep-card-pad)"
        aria-labelledby="distributor-details"
    >
        <h2 id="distributor-details" class="mb-4 text-lg font-semibold">
            Adatok
        </h2>
        <dl class="grid gap-4 text-sm sm:grid-cols-3">
            <div class="grid gap-1">
                <dt class="text-xs font-medium text-subtle">Adószám</dt>
                <dd class="font-mono">{{ distributor.vat_id ?? '–' }}</dd>
            </div>
            <div class="grid gap-1">
                <dt class="text-xs font-medium text-subtle">Telefonszám</dt>
                <dd>{{ distributor.phone ?? '–' }}</dd>
            </div>
            <div class="grid gap-1">
                <dt class="text-xs font-medium text-subtle">Kapcsolattartó</dt>
                <dd>{{ distributor.email }}</dd>
            </div>
        </dl>
    </section>

    <section class="grid gap-3" aria-labelledby="distributor-admins">
        <div class="flex items-center justify-between gap-3">
            <h2 id="distributor-admins" class="text-lg font-semibold">
                Adminisztrátorok
                <span class="text-sm font-normal text-subtle tabular-nums"
                    >({{ admins.length }})</span
                >
            </h2>
            <Button as-child>
                <Link
                    :href="
                        createAdmin({
                            query: { distributor: distributor.id },
                        })
                    "
                    ><UserPlus /> Adminisztrátor felvétele</Link
                >
            </Button>
        </div>

        <EmptyState
            v-if="admins.length === 0"
            :icon="ShieldCheck"
            title="Ehhez a disztribútorhoz még nem tartozik adminisztrátor"
            description="A disztribútor adminisztrátora veszi fel a cégeit, azok adminisztrátorait és tanulóit."
        />
        <DataTable v-else>
            <thead>
                <tr>
                    <th>Név</th>
                    <th>E-mail-cím</th>
                    <th>Felvéve</th>
                    <th><span class="sr-only">Műveletek</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="admin in admins" :key="admin.id">
                    <td class="font-medium">{{ admin.name }}</td>
                    <td>{{ admin.email }}</td>
                    <td class="tabular-nums">{{ admin.created_at }}</td>
                    <td>
                        <div class="flex justify-end gap-1">
                            <ConfirmAction
                                :title="`${admin.name} jelszavának visszaállítása`"
                                description="Új ideiglenes jelszó készül, amelyet e-mailben is megkap. A régi jelszó azonnal érvénytelen lesz."
                                confirm-label="Jelszó visszaállítása"
                                variant="default"
                                :action="passwordReset(admin.id)"
                            >
                                <Button variant="ghost" size="sm"
                                    >Jelszó visszaállítása</Button
                                >
                            </ConfirmAction>
                            <ConfirmAction
                                :title="`${admin.name} törlése`"
                                description="A fiók véglegesen törlődik, ez nem vonható vissza."
                                confirm-label="Adminisztrátor törlése"
                                :action="destroyAdmin(admin.id)"
                            >
                                <Button variant="ghost" size="sm"
                                    >Törlés</Button
                                >
                            </ConfirmAction>
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </section>

    <section class="grid gap-3" aria-labelledby="distributor-companies">
        <div class="flex items-center justify-between gap-3">
            <h2 id="distributor-companies" class="text-lg font-semibold">
                Cégek
                <span class="text-sm font-normal text-subtle tabular-nums"
                    >({{ companies.length }})</span
                >
            </h2>
            <Button variant="outline" as-child>
                <Link
                    :href="
                        createCompany({
                            query: { distributor: distributor.id },
                        })
                    "
                    ><Plus /> Cég felvétele</Link
                >
            </Button>
        </div>

        <EmptyState
            v-if="companies.length === 0"
            :icon="Building2"
            title="Ehhez a disztribútorhoz még nem tartozik cég"
            description="A cégeket a disztribútor adminisztrátora vagy Ön veheti fel."
        />
        <DataTable v-else>
            <thead>
                <tr>
                    <th>Cég</th>
                    <th>E-mail-cím</th>
                    <th class="is-num">Tanulók</th>
                    <th class="is-num">Adminisztrátorok</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="company in companies" :key="company.id">
                    <td class="font-medium">
                        <Link
                            :href="showCompany(company.id)"
                            class="text-link hover:underline"
                            >{{ company.name }}</Link
                        >
                    </td>
                    <td>{{ company.email }}</td>
                    <td class="is-num">{{ company.learners_count }}</td>
                    <td class="is-num">{{ company.admins_count }}</td>
                </tr>
            </tbody>
        </DataTable>
    </section>

    <section class="grid gap-3" aria-labelledby="distributor-courses">
        <div>
            <h2 id="distributor-courses" class="text-lg font-semibold">
                Kínálat
                <span class="text-sm font-normal text-subtle tabular-nums"
                    >({{ courses.length }} kurzus)</span
                >
            </h2>
            <p class="text-sm text-muted-foreground">
                Ezeket a kurzusokat adhatja tovább a disztribútor a cégeinek. A
                kurzus oldalán állíthatja be, mely disztribútorok kínálatában
                szerepel.
            </p>
        </div>

        <EmptyState
            v-if="courses.length === 0"
            :icon="BookOpen"
            title="A kínálat még üres"
            description="Nyisson meg egy kurzust a Képzések között, és jelölje ki ezt a disztribútort."
        />
        <DataTable v-else>
            <thead>
                <tr>
                    <th>Kurzus</th>
                    <th>Állapot</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="course in courses" :key="course.id">
                    <td class="font-medium">
                        <Link
                            :href="showCourse(course.id)"
                            class="text-link hover:underline"
                            >{{ course.title }}</Link
                        >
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
                </tr>
            </tbody>
        </DataTable>
    </section>
</template>
