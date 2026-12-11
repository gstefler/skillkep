<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ImageUp, Trash2 } from '@lucide/vue';
import ConfirmAction from '@/components/ConfirmAction.vue';
import CourseCover from '@/components/CourseCover.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { destroy, store } from '@/routes/manage/courses/image';

// The course's cover image in the course editor: preview, upload, removal.
// Without an image, learners see the same placeholder as the preview here.
defineProps<{
    courseId: number;
    imageUrl: string | null;
}>();
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-[16rem_1fr] sm:items-start">
        <CourseCover
            :id="courseId"
            :image-url="imageUrl"
            class="aspect-video w-full rounded-md border border-border"
        />

        <Form
            v-bind="store.form(courseId)"
            v-slot="{ errors, processing }"
            class="grid gap-2"
            :options="{ preserveScroll: true }"
            reset-on-success
        >
            <Label for="course-image">Borítókép</Label>
            <input
                id="course-image"
                type="file"
                name="image"
                accept="image/jpeg,image/png,image/webp"
                required
                class="kep-input text-sm file:mr-3 file:border-0 file:bg-transparent file:font-medium"
                aria-describedby="course-image-hint"
                :aria-invalid="errors.image ? 'true' : undefined"
            />
            <p id="course-image-hint" class="text-xs text-muted-foreground">
                JPG, PNG vagy WebP, legfeljebb 5 MB. A kártyán 16:9 arányban
                jelenik meg, legalább 320 × 180 képpont.
            </p>
            <InputError :message="errors.image" />
            <div class="flex flex-wrap gap-2">
                <Button type="submit" variant="outline" :disabled="processing"
                    ><ImageUp />
                    {{
                        imageUrl ? 'Borítókép cseréje' : 'Borítókép feltöltése'
                    }}</Button
                >
                <ConfirmAction
                    v-if="imageUrl"
                    title="Borítókép törlése"
                    description="A kurzus kártyáján ezután a helyettesítő kép jelenik meg."
                    confirm-label="Borítókép törlése"
                    :action="destroy(courseId)"
                >
                    <Button type="button" variant="ghost"
                        ><Trash2 /> Borítókép törlése</Button
                    >
                </ConfirmAction>
            </div>
        </Form>
    </div>
</template>
