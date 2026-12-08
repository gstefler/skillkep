<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { LogIn } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { redirect as companyLoginRedirect } from '@/routes/company-login';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import type { LoginMethod } from '@/types';

const props = defineProps<{
    status?: string;
    error?: string | null;
    canResetPassword: boolean;
    /** The login method of this address (ADR-0005, ADR-0006). */
    loginMethod: LoginMethod | null;
    loginMethodLabel: string | null;
    /** The company name, or the admin / partner portal's name. */
    organisation: string | null;
}>();

const usesProvider =
    props.loginMethod === 'microsoft' || props.loginMethod === 'google';

setLayoutProps({
    title: props.organisation
        ? `Bejelentkezés – ${props.organisation}`
        : 'Bejelentkezés',
    description: usesProvider
        ? `Lépjen be a céges ${props.loginMethodLabel} fiókjával.`
        : 'Adja meg e-mail-címét és jelszavát a belépéshez.',
});
</script>

<template>
    <Head title="Bejelentkezés" />

    <div
        v-if="status"
        class="mb-4 rounded-md border border-success-border bg-success-subtle px-3 py-2 text-sm font-medium text-success"
    >
        {{ status }}
    </div>

    <div
        v-if="error"
        role="alert"
        class="mb-4 rounded-md border border-destructive-border bg-destructive-subtle px-3 py-2 text-sm font-medium text-destructive"
    >
        {{ error }}
    </div>

    <div v-if="usesProvider" class="flex flex-col gap-4">
        <Button as-child class="w-full" data-test="provider-login-button">
            <a :href="companyLoginRedirect().url">
                <LogIn />
                Belépés {{ loginMethodLabel }} fiókkal
            </a>
        </Button>
        <p class="text-xs text-muted-foreground">
            Csak a cég által felvett felhasználók léphetnek be. Ha nem sikerül,
            forduljon a cég adminisztrátorához.
        </p>
    </div>

    <Form
        v-else
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">E-mail-cím</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="email"
                    placeholder="nev@ceg.hu"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Jelszó</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
                        :tabindex="5"
                    >
                        Elfelejtette a jelszavát?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    placeholder="Jelszó"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center justify-between">
                <Label for="remember" class="flex items-center space-x-3">
                    <Checkbox id="remember" name="remember" :tabindex="3" />
                    <span>Emlékezzen rám</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="mt-4 w-full"
                :tabindex="4"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Bejelentkezés
            </Button>
        </div>
    </Form>
</template>
