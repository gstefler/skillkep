<script setup lang="ts">
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { certificate } from '@/routes/courses';

// A plain link: the browser downloads the PDF, Inertia must not follow it.
defineProps<{ course: string }>();
</script>

<template>
    <Button as-child>
        <a :href="certificate.url(course)" download
            ><Download /> Tanúsítvány letöltése</a
        >
    </Button>
</template>
