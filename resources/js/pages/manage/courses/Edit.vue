<script setup lang="ts">
import { Form, Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import {
    CircleAlert,
    Eye,
    FileText,
    Layers,
    ListChecks,
    Lock,
    Pencil,
    Plus,
    Trash2,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import CourseImageField from '@/components/course-editor/CourseImageField.vue';
import ReorderButtons from '@/components/course-editor/ReorderButtons.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { moveId } from '@/lib/courseEditor';
import { dashboard } from '@/routes';
import { show as preview } from '@/routes/courses';
import {
    edit,
    index,
    sequentialModules,
    show,
    update,
} from '@/routes/manage/courses';
import {
    order as moduleOrder,
    store as storeModule,
} from '@/routes/manage/courses/modules';
import {
    destroy as destroyModule,
    edit as editModule,
} from '@/routes/manage/modules';

type ModuleRow = {
    id: number;
    title: string;
    description: string | null;
    prerequisite: string | null;
    materials_count: number;
    test: { questions_count: number; pass_score: number } | null;
};

const props = defineProps<{
    course: {
        id: number;
        title: string;
        slug: string;
        description: string | null;
        image_url: string | null;
        is_published: boolean;
        sequential_modules: boolean;
    };
    modules: ModuleRow[];
    learnersCount: number;
    canPreview: boolean;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Képzések', href: index() },
        { title: props.course.title, href: show(props.course.id) },
        { title: 'Tartalom szerkesztése', href: edit(props.course.id) },
    ],
});

const reordering = ref(false);

function move(position: number, delta: -1 | 1): void {
    const ids = moveId(
        props.modules.map((m) => m.id),
        position,
        delta,
    );

    router.put(
        moduleOrder.url(props.course.id),
        { module_ids: ids },
        {
            preserveScroll: true,
            onStart: () => (reordering.value = true),
            onFinish: () => (reordering.value = false),
        },
    );
}

function toggleSequential(): void {
    router.patch(
        sequentialModules.url(props.course.id),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`${course.title} szerkesztése`" />

    <PageHeader
        :title="course.title"
        description="Tartalom szerkesztése: a kurzus adatai, a modulok sorrendje, a tananyagok és a tesztek."
    >
        <template #actions>
            <Badge :variant="course.is_published ? 'success' : 'secondary'">{{
                course.is_published ? 'Közzétéve' : 'Piszkozat'
            }}</Badge>
            <Button v-if="canPreview" variant="outline" as-child>
                <Link :href="preview(course.slug)"><Eye /> Tanulói nézet</Link>
            </Button>
            <Button variant="outline" as-child>
                <Link :href="show(course.id)"
                    ><Users /> Hozzáférés kezelése</Link
                >
            </Button>
        </template>
    </PageHeader>

    <Alert v-if="course.is_published" variant="warning">
        <CircleAlert />
        <AlertDescription>
            A kurzus közzé van téve<template v-if="learnersCount > 0"
                >, és {{ learnersCount }} tanuló van beiratkozva</template
            >: minden mentett módosítás azonnal látszik a tanulóknak.
        </AlertDescription>
    </Alert>

    <!-- Course data -->
    <section
        class="grid gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
        aria-labelledby="course-data"
    >
        <h2 id="course-data" class="text-lg font-semibold">Alapadatok</h2>
        <Form
            v-bind="update.form(course.id)"
            v-slot="{ errors, processing }"
            class="grid max-w-2xl gap-4"
            :options="{ preserveScroll: true }"
        >
            <div class="grid gap-2">
                <Label for="title">Cím</Label>
                <Input
                    id="title"
                    name="title"
                    required
                    maxlength="255"
                    :default-value="course.title"
                />
                <InputError :message="errors.title" />
            </div>
            <div class="grid gap-2">
                <Label for="description">Leírás</Label>
                <textarea
                    id="description"
                    name="description"
                    rows="3"
                    maxlength="5000"
                    class="kep-textarea"
                    :value="course.description ?? ''"
                />
                <InputError :message="errors.description" />
            </div>
            <div>
                <Button type="submit" variant="outline" :disabled="processing"
                    >Adatok mentése</Button
                >
            </div>
        </Form>
        <label class="kep-switch">
            <input
                type="checkbox"
                :checked="course.sequential_modules"
                @change="toggleSequential"
            />
            Sorrendben teljesítendő modulok (a következő modul az előző teszt
            teljesítése után nyílik meg)
        </label>
        <CourseImageField
            :course-id="course.id"
            :image-url="course.image_url"
        />
    </section>

    <!-- Modules -->
    <section class="grid gap-3" aria-labelledby="course-modules">
        <div>
            <h2 id="course-modules" class="text-lg font-semibold">
                Modulok
                <span class="text-sm font-normal text-subtle tabular-nums"
                    >({{ modules.length }})</span
                >
            </h2>
            <p class="text-sm text-muted-foreground">
                A tanulók ebben a sorrendben látják a modulokat. Egy modul
                tananyagait és tesztjét a Szerkesztés gombbal nyithatja meg.
            </p>
        </div>

        <EmptyState
            v-if="modules.length === 0"
            :icon="Layers"
            title="A kurzusnak még nincs modulja"
            description="Vegye fel az első modult lent. Minden modulhoz tartozhat PDF- és videótananyag, valamint egy teszt."
        />

        <ol v-else class="grid gap-2">
            <li
                v-for="(module, position) in modules"
                :key="module.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-border bg-card p-(--kep-card-pad)"
            >
                <div class="min-w-0 flex-1 space-y-1">
                    <h3 class="font-semibold">
                        <span class="text-subtle tabular-nums"
                            >{{ position + 1 }}.</span
                        >
                        <Link
                            :href="editModule(module.id)"
                            class="text-link hover:underline"
                            >{{ module.title }}</Link
                        >
                    </h3>
                    <div
                        class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                    >
                        <span
                            class="inline-flex items-center gap-1 tabular-nums"
                            ><FileText class="size-3.5" aria-hidden="true" />
                            {{ module.materials_count }} tananyag</span
                        >
                        <Badge v-if="module.test" variant="info"
                            ><ListChecks /> Teszt:
                            {{ module.test.questions_count }} kérdés,
                            {{ module.test.pass_score }} %-tól sikeres</Badge
                        >
                        <Badge v-else variant="outline">Nincs teszt</Badge>
                        <Badge
                            v-if="
                                module.test && module.test.questions_count === 0
                            "
                            variant="warning"
                            ><CircleAlert /> A tesztben nincs kérdés</Badge
                        >
                        <Badge v-if="module.prerequisite" variant="outline"
                            ><Lock /> Feltétel: {{ module.prerequisite }}</Badge
                        >
                    </div>
                </div>
                <div class="flex items-center gap-1">
                    <ReorderButtons
                        :index="position"
                        :count="modules.length"
                        :label="module.title"
                        :disabled="reordering"
                        @move="(delta) => move(position, delta)"
                    />
                    <Button variant="outline" size="sm" as-child>
                        <Link :href="editModule(module.id)"
                            ><Pencil /> Szerkesztés</Link
                        >
                    </Button>
                    <ConfirmAction
                        :title="`${module.title} törlése`"
                        description="A modul a tananyagaival, a videóival és a tesztjével együtt véglegesen törlődik, és vele a tanulók tesztkitöltései is. Ez nem vonható vissza."
                        confirm-label="Modul törlése"
                        :action="destroyModule(module.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            :aria-label="`${module.title} törlése`"
                            title="Modul törlése"
                            ><Trash2
                        /></Button>
                    </ConfirmAction>
                </div>
            </li>
        </ol>

        <Form
            v-bind="storeModule.form(course.id)"
            v-slot="{ errors, processing }"
            class="grid gap-2 rounded-lg border border-dashed border-border-strong bg-card p-(--kep-card-pad)"
            :options="{ preserveScroll: true }"
        >
            <Label for="new-module">Új modul</Label>
            <div class="flex flex-wrap gap-2">
                <Input
                    id="new-module"
                    name="title"
                    required
                    maxlength="255"
                    placeholder="A modul címe"
                    class="max-w-md flex-1"
                />
                <Button type="submit" :disabled="processing"
                    ><Plus /> Modul hozzáadása</Button
                >
            </div>
            <InputError :message="errors.title" />
        </Form>
    </section>
</template>
