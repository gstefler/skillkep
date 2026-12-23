<script setup lang="ts">
import { FileSpreadsheet, FileText } from '@lucide/vue';
import { Button } from '@/components/ui/button';

// Plain links: the browser downloads the file, Inertia must not follow them.
defineProps<{ xlsx: string; pdf: string }>();
</script>

<template>
    <Button variant="outline" as-child>
        <a :href="xlsx" download><FileSpreadsheet /> Excel letöltése</a>
    </Button>
    <Button variant="outline" as-child>
        <a :href="pdf" download><FileText /> PDF letöltése</a>
    </Button>
</template>
