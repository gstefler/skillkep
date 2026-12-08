<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CircleAlert, Plus, Trash2 } from '@lucide/vue';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    questionTypeHints,
    questionTypeLabels,
    usesOptions,
} from '@/lib/courseEditor';
import type { EditableQuestion, QuestionType } from '@/lib/courseEditor';
import { update } from '@/routes/manage/questions';
import { store } from '@/routes/manage/tests/questions';

// Create or edit one test question (ADR-0009). Options keep their ids, so
// unchanged options still read correctly on earlier attempts' results.
const props = defineProps<{
    testId: number;
    /** The question to edit; null creates a new one. */
    question: EditableQuestion | null;
    /** Submitted attempts at the test, for the warning. */
    attemptsCount: number;
}>();

const open = defineModel<boolean>('open', { required: true });

type OptionDraft = {
    key: number;
    id: number | null;
    label: string;
    match: string;
    is_correct: boolean;
};

const MAX_OPTIONS = 20;
let nextKey = 1;

const blankOption = (): OptionDraft => ({
    key: nextKey++,
    id: null,
    label: '',
    match: '',
    is_correct: false,
});

const form = useForm({
    type: 'select_one' as QuestionType,
    prompt: '',
    points: 1,
    correct_answer: '' as string,
    options: [] as OptionDraft[],
});

// Laravel reports option errors as "options.0.label".
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

function load(): void {
    const q = props.question;

    form.defaults({
        type: q?.type ?? 'select_one',
        prompt: q?.prompt ?? '',
        points: q?.points ?? 1,
        correct_answer:
            q?.correct_answer ?? (q?.type === 'true_false' ? 'true' : ''),
        options: q
            ? q.options.map((o) => ({
                  key: nextKey++,
                  id: o.id,
                  label: o.label,
                  match: o.match ?? '',
                  is_correct: o.is_correct,
              }))
            : [blankOption(), blankOption()],
    });
    form.reset();
    form.clearErrors();
    ensureOptions();
}

watch(open, (isOpen) => {
    if (isOpen) {
        load();
    }
});

function ensureOptions(): void {
    if (usesOptions(form.type)) {
        while (form.options.length < 2) {
            form.options.push(blankOption());
        }
    }

    if (
        form.type === 'true_false' &&
        !['true', 'false'].includes(form.correct_answer)
    ) {
        form.correct_answer = 'true';
    }

    if (form.type === 'select_one') {
        // Keep at most one correct option.
        let seen = false;
        form.options.forEach((o) => {
            o.is_correct = o.is_correct && !seen;
            seen ||= o.is_correct;
        });
    }
}

watch(() => form.type, ensureOptions);

function addOption(): void {
    if (form.options.length < MAX_OPTIONS) {
        form.options.push(blankOption());
    }
}

function removeOption(index: number): void {
    form.options.splice(index, 1);
}

function markOnlyCorrect(index: number): void {
    form.options.forEach((o, i) => (o.is_correct = i === index));
}

function submit(): void {
    form.transform((data) => ({
        type: data.type,
        prompt: data.prompt,
        points: data.points,
        correct_answer:
            data.type === 'true_false' || data.type === 'write'
                ? data.correct_answer
                : null,
        options: usesOptions(data.type)
            ? data.options.map((o) => ({
                  id: o.id,
                  label: o.label,
                  match: data.type === 'pair' ? o.match : null,
                  is_correct: data.type === 'pair' ? false : o.is_correct,
              }))
            : [],
    }));

    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (props.question) {
        form.put(update.url(props.question.id), options);
    } else {
        form.post(store.url(props.testId), options);
    }
}

const isEditing = computed(() => props.question !== null);
const types = Object.entries(questionTypeLabels) as [QuestionType, string][];
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-2xl"
        >
            <DialogHeader>
                <DialogTitle>{{
                    isEditing ? 'Kérdés szerkesztése' : 'Kérdés hozzáadása'
                }}</DialogTitle>
                <DialogDescription>{{
                    questionTypeHints[form.type]
                }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" @submit.prevent="submit">
                <Alert v-if="isEditing && attemptsCount > 0" variant="warning">
                    <CircleAlert />
                    <AlertDescription>
                        A tesztet már {{ attemptsCount }} alkalommal
                        kitöltötték. A korábbi eredmények nem változnak, a
                        módosítás csak az új kitöltésekre érvényes.
                    </AlertDescription>
                </Alert>

                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <div class="grid gap-2">
                        <Label for="question-type">Kérdéstípus</Label>
                        <NativeSelect id="question-type" v-model="form.type">
                            <option
                                v-for="[value, label] in types"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </NativeSelect>
                        <InputError :message="errors.type" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="question-points">Pontszám</Label>
                        <Input
                            id="question-points"
                            v-model.number="form.points"
                            type="number"
                            min="1"
                            max="100"
                            required
                            class="tabular-nums"
                        />
                        <InputError :message="errors.points" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="question-prompt">{{
                        form.type === 'true_false' ? 'Állítás' : 'Kérdés'
                    }}</Label>
                    <textarea
                        id="question-prompt"
                        v-model="form.prompt"
                        rows="3"
                        required
                        maxlength="5000"
                        class="kep-textarea"
                        :aria-invalid="errors.prompt ? 'true' : undefined"
                    />
                    <InputError :message="errors.prompt" />
                </div>

                <!-- True / false -->
                <fieldset v-if="form.type === 'true_false'" class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">
                        Helyes válasz
                    </legend>
                    <div class="flex gap-6">
                        <label class="kep-check min-h-11 items-center">
                            <input
                                v-model="form.correct_answer"
                                type="radio"
                                name="correct_answer"
                                value="true"
                            />
                            Igaz
                        </label>
                        <label class="kep-check min-h-11 items-center">
                            <input
                                v-model="form.correct_answer"
                                type="radio"
                                name="correct_answer"
                                value="false"
                            />
                            Hamis
                        </label>
                    </div>
                    <InputError :message="errors.correct_answer" />
                </fieldset>

                <!-- Written answer -->
                <div v-else-if="form.type === 'write'" class="grid gap-2">
                    <Label for="question-answer">Elfogadott válasz</Label>
                    <Input
                        id="question-answer"
                        v-model="form.correct_answer"
                        required
                        maxlength="1000"
                    />
                    <InputError :message="errors.correct_answer" />
                </div>

                <!-- Choices and pairs -->
                <fieldset v-else class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">
                        {{
                            form.type === 'pair'
                                ? 'Párok (bal oldal → párja)'
                                : form.type === 'select_one'
                                  ? 'Válaszlehetőségek (jelölje meg a helyeset)'
                                  : 'Válaszlehetőségek (jelölje meg a helyeseket)'
                        }}
                    </legend>

                    <div
                        v-for="(option, index) in form.options"
                        :key="option.key"
                        class="grid gap-1"
                    >
                        <div class="flex items-center gap-2">
                            <input
                                v-if="form.type === 'select_one'"
                                type="radio"
                                name="correct_option"
                                class="size-4 shrink-0 accent-(--kep-primary)"
                                :checked="option.is_correct"
                                :aria-label="`${index + 1}. lehetőség helyes`"
                                @change="markOnlyCorrect(index)"
                            />
                            <input
                                v-else-if="form.type === 'select_multiple'"
                                v-model="option.is_correct"
                                type="checkbox"
                                class="size-4 shrink-0 accent-(--kep-primary)"
                                :aria-label="`${index + 1}. lehetőség helyes`"
                            />
                            <Input
                                v-model="option.label"
                                required
                                maxlength="1000"
                                :placeholder="
                                    form.type === 'pair'
                                        ? 'Bal oldal'
                                        : `${index + 1}. lehetőség`
                                "
                                :aria-label="
                                    form.type === 'pair'
                                        ? `${index + 1}. pár bal oldala`
                                        : `${index + 1}. lehetőség`
                                "
                                :aria-invalid="
                                    errors[`options.${index}.label`]
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <template v-if="form.type === 'pair'">
                                <span class="text-subtle" aria-hidden="true"
                                    >→</span
                                >
                                <Input
                                    v-model="option.match"
                                    required
                                    maxlength="1000"
                                    placeholder="Párja"
                                    :aria-label="`${index + 1}. pár jobb oldala`"
                                    :aria-invalid="
                                        errors[`options.${index}.match`]
                                            ? 'true'
                                            : undefined
                                    "
                                />
                            </template>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :disabled="form.options.length <= 2"
                                :aria-label="`${index + 1}. ${form.type === 'pair' ? 'pár' : 'lehetőség'} törlése`"
                                title="Törlés"
                                @click="removeOption(index)"
                                ><Trash2
                            /></Button>
                        </div>
                        <InputError
                            :message="
                                errors[`options.${index}.label`] ??
                                errors[`options.${index}.match`]
                            "
                        />
                    </div>

                    <InputError :message="errors.options" />

                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="form.options.length >= MAX_OPTIONS"
                            @click="addOption"
                            ><Plus />
                            {{
                                form.type === 'pair'
                                    ? 'Pár hozzáadása'
                                    : 'Lehetőség hozzáadása'
                            }}</Button
                        >
                    </div>
                </fieldset>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Mégse</Button
                    >
                    <Button type="submit" :disabled="form.processing">{{
                        isEditing ? 'Kérdés mentése' : 'Kérdés hozzáadása'
                    }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
