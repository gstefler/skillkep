<script setup lang="ts">
import { Form, Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Circle,
    CircleAlert,
    CircleCheck,
    FileText,
    ListChecks,
    Pencil,
    Plus,
    Trash2,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import MaterialUploader from '@/components/course-editor/MaterialUploader.vue';
import QuestionDialog from '@/components/course-editor/QuestionDialog.vue';
import ReorderButtons from '@/components/course-editor/ReorderButtons.vue';
import TestJsonImport from '@/components/course-editor/TestJsonImport.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatBytes, formatDuration } from '@/composables/useChunkedUpload';
import { moveId, questionTypeLabels } from '@/lib/courseEditor';
import type { EditableQuestion } from '@/lib/courseEditor';
import { dashboard } from '@/routes';
import { edit as editCourse, index, show } from '@/routes/manage/courses';
import {
    destroy as destroyMaterial,
    transcode,
    update as updateMaterial,
} from '@/routes/manage/materials';
import { destroy, edit, update } from '@/routes/manage/modules';
import { order as materialOrder } from '@/routes/manage/modules/materials';
import { store as storeTest } from '@/routes/manage/modules/test';
import { destroy as destroyQuestion } from '@/routes/manage/questions';
import {
    destroy as destroyTest,
    update as updateTest,
} from '@/routes/manage/tests';
import { order as questionOrder } from '@/routes/manage/tests/questions';

type Material = {
    id: number;
    title: string;
    type: 'pdf' | 'video';
    size: number;
    video_status: 'pending' | 'processing' | 'ready' | 'failed' | null;
    video_status_label: string | null;
    video_error: string | null;
    duration_seconds: number | null;
};

type ModuleTest = {
    id: number;
    title: string;
    description: string | null;
    pass_score: number;
    time_limit_minutes: number | null;
    attempts_count: number;
    questions: EditableQuestion[];
};

const props = defineProps<{
    course: {
        id: number;
        title: string;
        slug: string;
        is_published: boolean;
        sequential_modules: boolean;
    };
    module: {
        id: number;
        title: string;
        description: string | null;
        prerequisite_module_id: number | null;
        position: number;
    };
    modulesCount: number;
    previousModule: { id: number; title: string } | null;
    nextModule: { id: number; title: string } | null;
    prerequisiteOptions: { id: number; title: string }[];
    materials: Material[];
    unfinishedUploads: {
        id: string;
        filename: string;
        size: number;
        received_percent: number;
    }[];
    chunkSize: number;
    maxSize: number;
    /** JSON test import: superadmins only. */
    canImportTests: boolean;
    test: ModuleTest | null;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Irányítópult', href: dashboard() },
        { title: 'Képzések', href: index() },
        { title: props.course.title, href: show(props.course.id) },
        { title: 'Tartalom szerkesztése', href: editCourse(props.course.id) },
        { title: props.module.title, href: edit(props.module.id) },
    ],
});

// --- Module data ---------------------------------------------------------------
const prerequisite = ref<number | string>(
    props.module.prerequisite_module_id ?? '',
);

watch(
    () => props.module.prerequisite_module_id,
    (value) => (prerequisite.value = value ?? ''),
);

// --- Materials -------------------------------------------------------------------
const busy = ref(false);

function moveMaterial(position: number, delta: -1 | 1): void {
    router.put(
        materialOrder.url(props.module.id),
        {
            material_ids: moveId(
                props.materials.map((m) => m.id),
                position,
                delta,
            ),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}

const renaming = ref<Material | null>(null);
const renameOpen = computed({
    get: () => renaming.value !== null,
    set: (open: boolean) => {
        if (!open) {
            renaming.value = null;
        }
    },
});

// Videos are transcoded in the background: refresh their state until done.
let pollTimer: ReturnType<typeof setInterval> | null = null;

watch(
    () =>
        props.materials.some(
            (m) =>
                m.video_status === 'pending' || m.video_status === 'processing',
        ),
    (waiting) => {
        if (waiting && !pollTimer) {
            pollTimer = setInterval(
                () => router.reload({ only: ['materials'] }),
                5000,
            );
        } else if (!waiting && pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
});

const videoBadge = {
    pending: 'secondary',
    processing: 'info',
    ready: 'success',
    failed: 'destructive',
} as const;

// --- Test and questions ------------------------------------------------------------
const questionDialogOpen = ref(false);
const editedQuestion = ref<EditableQuestion | null>(null);

function openQuestion(question: EditableQuestion | null): void {
    editedQuestion.value = question;
    questionDialogOpen.value = true;
}

function moveQuestion(position: number, delta: -1 | 1): void {
    if (!props.test) {
        return;
    }

    router.put(
        questionOrder.url(props.test.id),
        {
            question_ids: moveId(
                props.test.questions.map((q) => q.id),
                position,
                delta,
            ),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}

const totalPoints = computed(
    () => props.test?.questions.reduce((sum, q) => sum + q.points, 0) ?? 0,
);

function answerSummary(question: EditableQuestion): string {
    if (question.type === 'true_false') {
        return question.correct_answer === 'true' ? 'Igaz' : 'Hamis';
    }

    return question.correct_answer ?? '';
}
</script>

<template>
    <Head :title="`${module.title} szerkesztése`" />

    <PageHeader
        :title="module.title"
        :description="`${module.position}. modul a(z) ${modulesCount} közül · ${course.title}`"
    >
        <template #actions>
            <Button v-if="previousModule" variant="outline" as-child>
                <Link
                    :href="edit(previousModule.id)"
                    :title="previousModule.title"
                    ><ArrowLeft /> Előző modul</Link
                >
            </Button>
            <Button v-if="nextModule" variant="outline" as-child>
                <Link :href="edit(nextModule.id)" :title="nextModule.title"
                    >Következő modul <ArrowRight
                /></Link>
            </Button>
        </template>
    </PageHeader>

    <Alert v-if="course.is_published" variant="warning">
        <CircleAlert />
        <AlertDescription>
            A kurzus közzé van téve: minden mentett módosítás azonnal látszik a
            tanulóknak.
        </AlertDescription>
    </Alert>

    <!-- Module data -->
    <section
        class="grid gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
        aria-labelledby="module-data"
    >
        <h2 id="module-data" class="text-lg font-semibold">A modul adatai</h2>
        <Form
            v-bind="update.form(module.id)"
            v-slot="{ errors, processing }"
            class="grid max-w-2xl gap-4"
            :options="{ preserveScroll: true }"
        >
            <div class="grid gap-2">
                <Label for="module-title">Cím</Label>
                <Input
                    id="module-title"
                    name="title"
                    required
                    maxlength="255"
                    :default-value="module.title"
                />
                <InputError :message="errors.title" />
            </div>
            <div class="grid gap-2">
                <Label for="module-description">Leírás</Label>
                <textarea
                    id="module-description"
                    name="description"
                    rows="3"
                    maxlength="5000"
                    class="kep-textarea"
                    :value="module.description ?? ''"
                />
                <InputError :message="errors.description" />
            </div>
            <div class="grid gap-2">
                <Label for="module-prerequisite">Előfeltétel</Label>
                <NativeSelect
                    id="module-prerequisite"
                    v-model="prerequisite"
                    name="prerequisite_module_id"
                    :disabled="course.sequential_modules"
                    class="max-w-md"
                >
                    <option value="">Nincs: a modul bármikor elérhető</option>
                    <option
                        v-for="option in prerequisiteOptions"
                        :key="option.id"
                        :value="option.id"
                    >
                        {{ option.title }} tesztjének teljesítése
                    </option>
                </NativeSelect>
                <p class="text-xs text-muted-foreground">
                    <template v-if="course.sequential_modules"
                        >A kurzus moduljai sorrendben nyílnak meg, ezért az
                        előfeltétel mindig az előző modul. Ezt a kurzus
                        alapadatainál lehet kikapcsolni.</template
                    >
                    <template v-else
                        >A modul csak a kiválasztott korábbi modul tesztjének
                        teljesítése után nyílik meg.</template
                    >
                </p>
                <InputError :message="errors.prerequisite_module_id" />
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" variant="outline" :disabled="processing"
                    >Adatok mentése</Button
                >
                <ConfirmAction
                    :title="`${module.title} törlése`"
                    description="A modul a tananyagaival, a videóival és a tesztjével együtt véglegesen törlődik, és vele a tanulók tesztkitöltései is. Ez nem vonható vissza."
                    confirm-label="Modul törlése"
                    :action="destroy(module.id)"
                >
                    <Button type="button" variant="ghost"
                        ><Trash2 /> Modul törlése</Button
                    >
                </ConfirmAction>
            </div>
        </Form>
    </section>

    <!-- Materials -->
    <section class="grid gap-3" aria-labelledby="module-materials">
        <div>
            <h2 id="module-materials" class="text-lg font-semibold">
                Tananyagok
                <span class="text-sm font-normal text-subtle tabular-nums"
                    >({{ materials.length }})</span
                >
            </h2>
            <p class="text-sm text-muted-foreground">
                A tanulók ebben a sorrendben látják a tananyagokat. A videókat a
                rendszer a háttérben dolgozza fel; addig a tanulók nem
                játszhatják le őket.
            </p>
        </div>

        <ul
            v-if="materials.length > 0"
            class="grid divide-y divide-border rounded-lg border border-border bg-card"
        >
            <li
                v-for="(material, position) in materials"
                :key="material.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 px-(--kep-card-pad) py-3"
            >
                <component
                    :is="material.type === 'video' ? Video : FileText"
                    class="size-4 shrink-0 text-subtle"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{
                        material.title
                    }}</span>
                    <span
                        class="block text-xs text-muted-foreground tabular-nums"
                        >{{ material.type === 'video' ? 'Videó' : 'PDF' }} ·
                        {{
                            material.duration_seconds
                                ? formatDuration(material.duration_seconds)
                                : formatBytes(material.size)
                        }}</span
                    >
                </span>
                <Badge
                    v-if="material.video_status"
                    :variant="videoBadge[material.video_status]"
                    :title="material.video_error ?? undefined"
                    >{{ material.video_status_label }}</Badge
                >
                <ConfirmAction
                    v-if="material.video_status === 'failed'"
                    :title="`${material.title} újrafeldolgozása`"
                    :description="
                        material.video_error ??
                        'A videó feldolgozása újraindul a háttérben.'
                    "
                    confirm-label="Feldolgozás újraindítása"
                    variant="default"
                    :action="transcode(material.id)"
                >
                    <Button variant="ghost" size="sm"
                        >Feldolgozás újraindítása</Button
                    >
                </ConfirmAction>
                <div class="flex items-center gap-1">
                    <ReorderButtons
                        :index="position"
                        :count="materials.length"
                        :label="material.title"
                        :disabled="busy"
                        @move="(delta) => moveMaterial(position, delta)"
                    />
                    <Button
                        variant="ghost"
                        size="icon"
                        :aria-label="`${material.title} átnevezése`"
                        title="Átnevezés"
                        @click="renaming = material"
                        ><Pencil
                    /></Button>
                    <ConfirmAction
                        :title="`${material.title} törlése`"
                        description="A tananyag és a fájlja véglegesen törlődik. Ez nem vonható vissza."
                        confirm-label="Tananyag törlése"
                        :action="destroyMaterial(material.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            :aria-label="`${material.title} törlése`"
                            title="Törlés"
                            ><Trash2
                        /></Button>
                    </ConfirmAction>
                </div>
            </li>
        </ul>

        <MaterialUploader
            :module-id="module.id"
            :max-size="maxSize"
            :unfinished-uploads="unfinishedUploads"
        />
    </section>

    <!-- Test -->
    <section class="grid gap-3" aria-labelledby="module-test">
        <div>
            <h2 id="module-test" class="text-lg font-semibold">Teszt</h2>
            <p class="text-sm text-muted-foreground">
                A modul akkor számít teljesítettnek, ha a tanuló sikeresen
                kitölti a tesztjét. Teszt nélküli modul nem számít bele a kurzus
                haladásába.
            </p>
        </div>

        <EmptyState
            v-if="!test"
            :icon="ListChecks"
            title="Ennek a modulnak nincs tesztje"
            description="A teszt 60 %-os sikerességi határral, időkorlát nélkül jön létre; ezek utána módosíthatók. Öt kérdéstípus közül választhat."
        >
            <Button
                :disabled="busy"
                @click="
                    router.post(
                        storeTest.url(module.id),
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => (busy = true),
                            onFinish: () => (busy = false),
                        },
                    )
                "
                ><Plus /> Teszt létrehozása</Button
            >
            <TestJsonImport
                v-if="canImportTests"
                :module-id="module.id"
                :has-questions="false"
            />
        </EmptyState>

        <template v-else>
            <div
                class="grid gap-5 rounded-lg border border-border bg-card p-(--kep-card-pad)"
            >
                <Alert v-if="test.attempts_count > 0" variant="info">
                    <CircleAlert />
                    <AlertDescription>
                        A tesztet eddig {{ test.attempts_count }} alkalommal
                        kezdték el. A már leadott kitöltések pontszáma nem
                        változik; a módosítások az új kitöltésekre érvényesek.
                    </AlertDescription>
                </Alert>

                <Form
                    v-bind="updateTest.form(test.id)"
                    v-slot="{ errors, processing }"
                    class="grid max-w-2xl gap-4"
                    :options="{ preserveScroll: true }"
                >
                    <div class="grid gap-2">
                        <Label for="test-title">A teszt címe</Label>
                        <Input
                            id="test-title"
                            name="title"
                            required
                            maxlength="255"
                            :default-value="test.title"
                        />
                        <InputError :message="errors.title" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="test-pass-score"
                                >Sikeres teszt határa (%)</Label
                            >
                            <Input
                                id="test-pass-score"
                                name="pass_score"
                                type="number"
                                min="1"
                                max="100"
                                required
                                class="max-w-32 tabular-nums"
                                :default-value="test.pass_score"
                            />
                            <InputError :message="errors.pass_score" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="test-time-limit"
                                >Időkorlát (perc)</Label
                            >
                            <Input
                                id="test-time-limit"
                                name="time_limit_minutes"
                                type="number"
                                min="1"
                                max="600"
                                placeholder="Nincs"
                                class="max-w-32 tabular-nums"
                                :default-value="test.time_limit_minutes ?? ''"
                            />
                            <InputError :message="errors.time_limit_minutes" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="test-description"
                            >Útmutató a tanulónak</Label
                        >
                        <textarea
                            id="test-description"
                            name="description"
                            rows="2"
                            maxlength="5000"
                            class="kep-textarea"
                            :value="test.description ?? ''"
                        />
                        <InputError :message="errors.description" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing"
                            >Teszt mentése</Button
                        >
                        <ConfirmAction
                            title="A teszt törlése"
                            :description="
                                test.attempts_count > 0
                                    ? `A teszt a kérdéseivel és mind a(z) ${test.attempts_count} kitöltésével együtt törlődik. A tanulók elveszítik a modul teljesítését. Ez nem vonható vissza.`
                                    : 'A teszt a kérdéseivel együtt véglegesen törlődik. Ez nem vonható vissza.'
                            "
                            confirm-label="Teszt törlése"
                            :action="destroyTest(test.id)"
                        >
                            <Button type="button" variant="ghost"
                                ><Trash2 /> Teszt törlése</Button
                            >
                        </ConfirmAction>
                    </div>
                </Form>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-3">
                <h3 class="text-base font-semibold">
                    Kérdések
                    <span class="text-sm font-normal text-subtle tabular-nums"
                        >({{ test.questions.length }} kérdés,
                        {{ totalPoints }} pont)</span
                    >
                </h3>
                <div class="flex flex-wrap gap-2">
                    <TestJsonImport
                        v-if="canImportTests"
                        :module-id="module.id"
                        :has-questions="test.questions.length > 0"
                    />
                    <Button @click="openQuestion(null)"
                        ><Plus /> Kérdés hozzáadása</Button
                    >
                </div>
            </div>

            <Alert v-if="test.questions.length === 0" variant="warning">
                <CircleAlert />
                <AlertDescription>
                    A tesztben még nincs kérdés, így a tanulók nem tudják
                    teljesíteni.
                </AlertDescription>
            </Alert>

            <ol v-else class="grid gap-2">
                <li
                    v-for="(question, position) in test.questions"
                    :key="question.id"
                    class="grid gap-3 rounded-lg border border-border bg-card p-(--kep-card-pad)"
                >
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-sm font-semibold text-subtle tabular-nums"
                                    >{{ position + 1 }}.</span
                                >
                                <Badge variant="secondary">{{
                                    questionTypeLabels[question.type]
                                }}</Badge>
                                <span
                                    class="text-xs text-muted-foreground tabular-nums"
                                    >{{ question.points }} pont</span
                                >
                            </div>
                            <p class="text-sm whitespace-pre-line">
                                {{ question.prompt }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1">
                            <ReorderButtons
                                :index="position"
                                :count="test.questions.length"
                                :label="`${position + 1}. kérdés`"
                                :disabled="busy"
                                @move="(delta) => moveQuestion(position, delta)"
                            />
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`${position + 1}. kérdés szerkesztése`"
                                title="Szerkesztés"
                                @click="openQuestion(question)"
                                ><Pencil
                            /></Button>
                            <ConfirmAction
                                :title="`${position + 1}. kérdés törlése`"
                                description="A kérdés és a rá adott válaszok törlődnek. A már leadott kitöltések pontszáma nem változik."
                                confirm-label="Kérdés törlése"
                                :action="destroyQuestion(question.id)"
                            >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`${position + 1}. kérdés törlése`"
                                    title="Törlés"
                                    ><Trash2
                                /></Button>
                            </ConfirmAction>
                        </div>
                    </div>

                    <p
                        v-if="
                            question.type === 'true_false' ||
                            question.type === 'write'
                        "
                        class="flex items-center gap-1.5 text-sm"
                    >
                        <CircleCheck
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        <span class="text-muted-foreground"
                            >Helyes válasz:</span
                        >
                        {{ answerSummary(question) }}
                    </p>
                    <ul
                        v-else-if="question.type === 'pair'"
                        class="grid gap-1 text-sm"
                    >
                        <li
                            v-for="option in question.options"
                            :key="option.id ?? option.label"
                        >
                            {{ option.label }}
                            <span class="text-subtle" aria-hidden="true">→</span
                            ><span class="sr-only">párja:</span>
                            {{ option.match }}
                        </li>
                    </ul>
                    <ul v-else class="grid gap-1 text-sm">
                        <li
                            v-for="option in question.options"
                            :key="option.id ?? option.label"
                            class="flex items-center gap-1.5"
                        >
                            <CircleCheck
                                v-if="option.is_correct"
                                class="size-4 text-success"
                                aria-hidden="true"
                            />
                            <Circle
                                v-else
                                class="size-4 text-disabled"
                                aria-hidden="true"
                            />
                            <span>{{ option.label }}</span>
                            <span
                                v-if="option.is_correct"
                                class="text-xs text-success"
                                >helyes</span
                            >
                        </li>
                    </ul>
                </li>
            </ol>

            <QuestionDialog
                v-model:open="questionDialogOpen"
                :test-id="test.id"
                :question="editedQuestion"
                :attempts-count="test.attempts_count"
            />
        </template>
    </section>

    <!-- Rename a material -->
    <Dialog v-model:open="renameOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Tananyag átnevezése</DialogTitle>
                <DialogDescription
                    >A tanulók ezen a néven látják a
                    tananyagot.</DialogDescription
                >
            </DialogHeader>
            <Form
                v-if="renaming"
                v-bind="updateMaterial.form(renaming.id)"
                v-slot="{ errors, processing }"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                @success="renaming = null"
            >
                <div class="grid gap-2">
                    <Label for="material-title">Név</Label>
                    <Input
                        id="material-title"
                        name="title"
                        required
                        maxlength="255"
                        :default-value="renaming.title"
                    />
                    <InputError :message="errors.title" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="renaming = null"
                        >Mégse</Button
                    >
                    <Button type="submit" :disabled="processing"
                        >Név mentése</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
