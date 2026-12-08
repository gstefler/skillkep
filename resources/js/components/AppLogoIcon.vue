<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

// Skill K.E.P mark: an open book whose right page rises, on the brand tile.
// Follows tenant branding, because it is drawn with the primary tokens.
// Source files: design-system/logo/.
const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        aria-hidden="true"
        :class="cn('size-7 shrink-0', props.class)"
    >
        <rect width="64" height="64" rx="14" class="fill-primary" />
        <g class="fill-primary-foreground">
            <path d="M10 24c7-3 13-3 20 0v26c-7-3-13-3-20 0z" />
            <path d="M34 24c6-5 13-8 20-9v26c-7 1-14 4-20 9z" />
        </g>
    </svg>
</template>
