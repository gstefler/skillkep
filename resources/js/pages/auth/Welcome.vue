<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

// The bare domain (ADR-0006): no login here, only a pointer to the company's
// own address. Also where a failed OAuth callback lands without a company.
defineOptions({
    layout: {
        title: 'Skill K.E.P',
        description: 'Céges tanulási portál.',
    },
});

defineProps<{
    example: string;
    error?: string | null;
}>();
</script>

<template>
    <Head title="Skill K.E.P" />

    <div
        v-if="error"
        role="alert"
        class="mb-4 rounded-md border border-destructive-border bg-destructive-subtle px-3 py-2 text-sm font-medium text-destructive"
    >
        {{ error }}
    </div>

    <div class="grid gap-3 text-sm">
        <p>
            A belépéshez használja a cége saját címét, például
            <span class="font-mono">{{ example }}</span
            >.
        </p>
        <p class="text-muted-foreground">
            Ha nem tudja a címet, kérdezze meg a cég kapcsolattartóját vagy
            HR-esét.
        </p>
    </div>
</template>
