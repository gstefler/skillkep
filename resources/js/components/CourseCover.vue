<script setup lang="ts">
import { BookOpen } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

// A course's cover image, or a tinted placeholder with the course icon when
// it has none. The tint follows the course id, so cards differ.
const props = defineProps<{
    id: number;
    imageUrl: string | null;
    class?: string;
}>();

const tones = [
    'bg-chart-1/15 text-chart-1',
    'bg-chart-2/15 text-chart-2',
    'bg-chart-3/15 text-chart-3',
    'bg-chart-4/15 text-chart-4',
    'bg-chart-5/15 text-chart-5',
    'bg-chart-6/15 text-chart-6',
];

const tone = computed(() => tones[props.id % tones.length]);
</script>

<template>
    <div :class="cn('overflow-hidden bg-muted', props.class)">
        <img
            v-if="imageUrl"
            :src="imageUrl"
            alt=""
            loading="lazy"
            class="size-full object-cover"
        />
        <div
            v-else
            :class="cn('flex size-full items-center justify-center', tone)"
        >
            <BookOpen class="size-1/4 max-h-16 max-w-16" aria-hidden="true" />
        </div>
    </div>
</template>
