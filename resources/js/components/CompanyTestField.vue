<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { useRole } from '@/composables/useRole';

// Superadmin only: a test company stays out of billing (ADR-0010).
const props = defineProps<{
    errors: Record<string, string>;
    checked?: boolean;
}>();

const { isSuperAdmin } = useRole();
const isTest = ref(props.checked ?? false);
</script>

<template>
    <div v-if="isSuperAdmin" class="grid gap-2">
        <!-- An unchecked checkbox is not submitted, so the value travels here. -->
        <input type="hidden" name="is_test" :value="isTest ? 1 : 0" />
        <label class="kep-switch">
            <input
                v-model="isTest"
                type="checkbox"
                aria-describedby="is_test-hint"
            />
            Teszt cég
        </label>
        <p id="is_test-hint" class="text-xs text-muted-foreground">
            A teszt cég minden más szempontból ugyanúgy működik, de a tanulói
            nem jelennek meg a kimutatásokban és az elszámolásokban. A kapcsolót
            kikapcsolva a még el nem számolt tételei számlázandóvá válnak.
        </p>
        <InputError :message="errors.is_test" />
    </div>
</template>
