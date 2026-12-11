<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { FileJson } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/manage/modules/test-import';

// Import a module's test questions from a JSON file (superadmins only; the
// server checks the whole file before saving anything).
defineProps<{
    moduleId: number;
    /** Whether the test already has questions, which may be replaced. */
    hasQuestions: boolean;
}>();

const open = ref(false);

const example = `[
  { "type": "select_one", "prompt": "Mennyi 2 + 2?",
    "options": ["3", "4", "5"], "answer": "4", "points": 1 },
  { "type": "select_multiple", "prompt": "Melyik páros?",
    "options": ["1", "2", "4"], "answer": ["2", "4"] },
  { "type": "true_false", "prompt": "A Föld gömbölyű.", "answer": true },
  { "type": "write", "prompt": "Magyarország fővárosa?", "answer": "Budapest" },
  { "type": "pair", "prompt": "Párosítsa!",
    "pairs": [{ "key": "H2O", "value": "víz" }, { "key": "NaCl", "value": "só" }] }
]`;
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button variant="outline"><FileJson /> Importálás JSON-ból</Button>
        </DialogTrigger>
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Kérdések importálása JSON-ból</DialogTitle>
                <DialogDescription>
                    A fájl kérdések listája. Ha bármelyik kérdés hibás, semmi
                    nem mentődik, és a hibák itt jelennek meg.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="store.form(moduleId)"
                v-slot="{ errors, processing }"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                reset-on-success
                @success="open = false"
            >
                <div class="grid gap-2">
                    <Label for="test-json-file">JSON-fájl</Label>
                    <input
                        id="test-json-file"
                        type="file"
                        name="file"
                        accept="application/json,.json"
                        required
                        class="kep-input text-sm file:mr-3 file:border-0 file:bg-transparent file:font-medium"
                        :aria-invalid="errors.file ? 'true' : undefined"
                    />
                    <InputError :message="errors.file" />
                </div>

                <label v-if="hasQuestions" class="kep-switch">
                    <input type="checkbox" name="replace" value="1" />
                    A meglévő kérdések cseréje (különben a végükre kerülnek az
                    újak)
                </label>

                <details class="text-sm">
                    <summary class="cursor-pointer font-medium">
                        A fájl formátuma
                    </summary>
                    <p class="mt-2 text-muted-foreground">
                        Típusok: <code>select_one</code>,
                        <code>select_multiple</code>, <code>true_false</code>,
                        <code>write</code>, <code>pair</code>. A
                        <code>points</code> elhagyható (alapértelmezés: 1). A
                        helyes válasz szó szerint egyezzen a válaszlehetőséggel.
                    </p>
                    <pre
                        class="mt-2 overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs"
                        >{{ example }}</pre>
                </details>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Mégse</Button
                    >
                    <Button type="submit" :disabled="processing"
                        >Kérdések importálása</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
