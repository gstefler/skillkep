<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BookOpen, CircleCheck, LayoutGrid, List } from '@lucide/vue';
import { ref, watch } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/courses';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Képzéseim', href: index() }],
    },
});

type CourseCard = {
    id: number;
    slug: string;
    title: string;
    description: string | null;
    image_url: string | null;
    modules_count: number;
    tests_count: number;
    passed_count: number;
    percent: number;
    completed: boolean;
    enrolled_at: string | null;
};

defineProps<{ courses: CourseCard[] }>();

// Cards by default; the learner's choice is remembered in this browser.
type View = 'cards' | 'list';
const STORAGE_KEY = 'skillkep.courses.view';
const stored =
    typeof window !== 'undefined'
        ? window.localStorage.getItem(STORAGE_KEY)
        : null;
const view = ref<View>(stored === 'list' ? 'list' : 'cards');
watch(view, (value) => window.localStorage.setItem(STORAGE_KEY, value));

const percent = (value: number) =>
    `${value.toLocaleString('hu-HU', { maximumFractionDigits: 1 })} %`;
</script>

<template>
    <Head title="Képzéseim" />

    <PageHeader
        title="Képzéseim"
        description="Azok a képzések, amelyekhez a szervezete hozzáférést adott."
    >
        <template v-if="courses.length > 0" #actions>
            <div
                role="group"
                aria-label="Megjelenítés"
                class="inline-flex rounded-md border border-border bg-card p-0.5"
            >
                <Button
                    variant="ghost"
                    size="sm"
                    :aria-pressed="view === 'cards'"
                    :class="view === 'cards' ? 'bg-muted' : ''"
                    @click="view = 'cards'"
                    ><LayoutGrid /> Kártyák</Button
                >
                <Button
                    variant="ghost"
                    size="sm"
                    :aria-pressed="view === 'list'"
                    :class="view === 'list' ? 'bg-muted' : ''"
                    @click="view = 'list'"
                    ><List /> Lista</Button
                >
            </div>
        </template>
    </PageHeader>

    <EmptyState
        v-if="courses.length === 0"
        :icon="BookOpen"
        title="Még nincs hozzárendelt képzés"
        description="Amint a szervezete képzést rendel Önhöz, itt jelenik meg."
    />

    <!-- Cards -->
    <ul
        v-else-if="view === 'cards'"
        class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
    >
        <li v-for="course in courses" :key="course.id">
            <Link
                :href="show(course.slug)"
                class="grid h-full grid-rows-[auto_1fr] overflow-hidden rounded-lg border border-border bg-card transition-colors hover:border-border-strong focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                <CourseCover
                    :id="course.id"
                    :image-url="course.image_url"
                    class="aspect-video w-full border-b border-border"
                />
                <div class="grid content-start gap-3 p-(--kep-card-pad)">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-base font-semibold">
                            {{ course.title }}
                        </h2>
                        <Badge v-if="course.completed" variant="achievement"
                            ><CircleCheck /> Teljesítve</Badge
                        >
                    </div>
                    <p
                        v-if="course.description"
                        class="line-clamp-2 text-sm text-muted-foreground"
                    >
                        {{ course.description }}
                    </p>
                    <p class="text-xs text-subtle tabular-nums">
                        {{ course.modules_count }} modul
                        <template v-if="course.enrolled_at">
                            · hozzáférés: {{ course.enrolled_at }}</template
                        >
                    </p>
                    <div v-if="course.tests_count > 0" class="grid gap-1.5">
                        <div
                            class="flex justify-between text-xs text-muted-foreground tabular-nums"
                        >
                            <span
                                >{{ course.passed_count }} /
                                {{ course.tests_count }} teszt teljesítve</span
                            >
                            <span>{{ percent(course.percent) }}</span>
                        </div>
                        <ProgressBar
                            :value="course.percent"
                            :tone="course.completed ? 'success' : 'primary'"
                            :label="`${course.title} haladás`"
                        />
                    </div>
                </div>
            </Link>
        </li>
    </ul>

    <!-- List -->
    <ul
        v-else
        class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-card"
    >
        <li v-for="course in courses" :key="course.id">
            <Link
                :href="show(course.slug)"
                class="flex items-center gap-4 p-3 transition-colors hover:bg-bg-subtle focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            >
                <CourseCover
                    :id="course.id"
                    :image-url="course.image_url"
                    class="aspect-video w-24 shrink-0 rounded-md sm:w-32"
                />
                <div class="grid min-w-0 flex-1 gap-1">
                    <div class="flex items-center gap-2">
                        <h2 class="truncate text-sm font-semibold">
                            {{ course.title }}
                        </h2>
                        <Badge v-if="course.completed" variant="achievement"
                            ><CircleCheck /> Teljesítve</Badge
                        >
                    </div>
                    <p class="text-xs text-subtle tabular-nums">
                        {{ course.modules_count }} modul
                        <template v-if="course.tests_count > 0">
                            · {{ course.passed_count }} /
                            {{ course.tests_count }} teszt teljesítve</template
                        >
                        <template v-if="course.enrolled_at">
                            · hozzáférés: {{ course.enrolled_at }}</template
                        >
                    </p>
                </div>
                <div
                    v-if="course.tests_count > 0"
                    class="hidden w-40 shrink-0 gap-1 sm:grid"
                >
                    <span
                        class="text-right text-xs text-muted-foreground tabular-nums"
                        >{{ percent(course.percent) }}</span
                    >
                    <ProgressBar
                        :value="course.percent"
                        :tone="course.completed ? 'success' : 'primary'"
                        :label="`${course.title} haladás`"
                    />
                </div>
            </Link>
        </li>
    </ul>
</template>
