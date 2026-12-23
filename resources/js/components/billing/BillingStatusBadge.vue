<script setup lang="ts">
import { Ban, CircleCheck, Clock, Hourglass, Lock } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import type { BillingStatus } from '@/lib/billing';

// Billing status by colour, icon and text together.
defineProps<{ status: BillingStatus; label: string }>();

const looks = {
    pending: { variant: 'secondary', icon: Hourglass },
    open: { variant: 'warning', icon: Clock },
    closed: { variant: 'info', icon: Lock },
    invoiced: { variant: 'success', icon: CircleCheck },
    excluded: { variant: 'outline', icon: Ban },
} as const;
</script>

<template>
    <Badge :variant="looks[status].variant">
        <component :is="looks[status].icon" aria-hidden="true" />
        {{ label }}
    </Badge>
</template>
