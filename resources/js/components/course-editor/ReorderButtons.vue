<script setup lang="ts">
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { Button } from '@/components/ui/button';

// Move-up / move-down pair for an ordered list. Buttons rather than drag and
// drop: they work with keyboard, screen readers and touch alike.
defineProps<{
    index: number;
    count: number;
    /** Name of the item, for the buttons' accessible labels. */
    label: string;
    disabled?: boolean;
}>();

const emit = defineEmits<{ move: [delta: -1 | 1] }>();
</script>

<template>
    <div class="flex gap-1">
        <Button
            variant="ghost"
            size="icon"
            :disabled="disabled || index === 0"
            :aria-label="`${label} feljebb mozgatása`"
            title="Feljebb mozgatás"
            @click="emit('move', -1)"
        >
            <ArrowUp />
        </Button>
        <Button
            variant="ghost"
            size="icon"
            :disabled="disabled || index === count - 1"
            :aria-label="`${label} lejjebb mozgatása`"
            title="Lejjebb mozgatás"
            @click="emit('move', 1)"
        >
            <ArrowDown />
        </Button>
    </div>
</template>
