<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { LoginMethod } from '@/types';

// The company's login address and method (ADR-0005, ADR-0006). Rendered in
// OrganisationForm's `extra` slot, so the fields submit with that form.
const props = defineProps<{
    errors: Record<string, string | undefined>;
    domain: string;
    loginMethods: { value: LoginMethod; label: string; available: boolean }[];
    company?: {
        subdomain: string;
        login_method: LoginMethod;
        microsoft_tenant_id: string | null;
        google_domain: string | null;
    };
}>();

const method = ref<LoginMethod>(props.company?.login_method ?? 'password');
</script>

<template>
    <fieldset
        class="grid gap-5 rounded-lg border border-border p-(--kep-card-pad)"
    >
        <legend class="px-1 text-sm font-semibold">Belépés</legend>

        <div class="grid gap-2">
            <Label for="subdomain">Belépési cím</Label>
            <div class="flex items-center gap-2">
                <Input
                    id="subdomain"
                    name="subdomain"
                    :required="company !== undefined"
                    :default-value="company?.subdomain"
                    placeholder="cegnev"
                    autocomplete="off"
                    spellcheck="false"
                    class="font-mono"
                    :aria-invalid="errors.subdomain ? 'true' : undefined"
                    aria-describedby="subdomain-hint"
                />
                <span class="font-mono text-sm text-muted-foreground"
                    >.{{ domain }}</span
                >
            </div>
            <p id="subdomain-hint" class="text-xs text-muted-foreground">
                <template v-if="company"
                    >Ha módosítja, a régi cím azonnal megszűnik; értesítse a cég
                    felhasználóit.</template
                >
                <template v-else
                    >Kisbetű, szám és kötőjel. Üresen hagyva a cég nevéből
                    készül.</template
                >
            </p>
            <InputError :message="errors.subdomain" />
        </div>

        <div class="grid gap-2">
            <Label for="login_method">Belépési mód</Label>
            <NativeSelect
                id="login_method"
                v-model="method"
                name="login_method"
                required
                :aria-invalid="errors.login_method ? 'true' : undefined"
                aria-describedby="login_method-hint"
            >
                <option
                    v-for="option in loginMethods"
                    :key="option.value"
                    :value="option.value"
                    :disabled="!option.available && option.value !== method"
                >
                    {{ option.label
                    }}{{ option.available ? '' : ' (nincs beállítva)' }}
                </option>
            </NativeSelect>
            <p id="login_method-hint" class="text-xs text-muted-foreground">
                A cég minden felhasználója így lép be. Microsoft 365 és Google
                esetén csak a felvett felhasználók léphetnek be, a cég saját
                fiókjával.
            </p>
            <InputError :message="errors.login_method" />
        </div>

        <div v-if="method === 'microsoft'" class="grid gap-2">
            <Label for="microsoft_tenant_id">Microsoft-bérlőazonosító</Label>
            <Input
                id="microsoft_tenant_id"
                name="microsoft_tenant_id"
                required
                :default-value="company?.microsoft_tenant_id ?? ''"
                placeholder="00000000-0000-0000-0000-000000000000"
                autocomplete="off"
                spellcheck="false"
                class="font-mono"
                :aria-invalid="errors.microsoft_tenant_id ? 'true' : undefined"
                aria-describedby="microsoft_tenant_id-hint"
            />
            <p
                id="microsoft_tenant_id-hint"
                class="text-xs text-muted-foreground"
            >
                A cég informatikusa a Microsoft Entra felügyeleti központ
                Áttekintés oldalán találja (Bérlőazonosító / Tenant ID).
            </p>
            <InputError :message="errors.microsoft_tenant_id" />
        </div>

        <div v-if="method === 'google'" class="grid gap-2">
            <Label for="google_domain">Google Workspace-domain</Label>
            <Input
                id="google_domain"
                name="google_domain"
                required
                :default-value="company?.google_domain ?? ''"
                placeholder="ceg.hu"
                autocomplete="off"
                spellcheck="false"
                class="font-mono"
                :aria-invalid="errors.google_domain ? 'true' : undefined"
                aria-describedby="google_domain-hint"
            />
            <p id="google_domain-hint" class="text-xs text-muted-foreground">
                A cég fő domainje a Google Workspace-ben. Személyes
                Gmail-fiókkal nem lehet belépni.
            </p>
            <InputError :message="errors.google_domain" />
        </div>

        <p
            v-if="company && method !== company.login_method"
            class="text-xs text-muted-foreground"
        >
            <template v-if="method === 'password'"
                >Jelszavas belépésre váltva a felhasználóknak új jelszó kell:
                mentés után állítsa vissza a jelszavukat.</template
            >
            <template v-else
                >Mentés után a felhasználók a következő belépéskor a céges
                fiókjukkal azonosítják magukat.</template
            >
        </p>
    </fieldset>
</template>
