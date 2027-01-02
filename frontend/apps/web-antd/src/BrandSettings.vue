<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t as tr } from '@vben/locales';
import { preferences } from '@vben/preferences';

import { Alert, Button, Input, InputPassword } from 'ant-design-vue';

import { refreshBrand } from './branding';
import { initials, makeLogo } from './brandLogo';
import { languages } from './languages';
import { loginName } from './loginLocale';
import {
    type Brand,
    branding,
    type BrandText,
    localizedBrand,
    panel,
} from './panel';
import { usePlatform } from './platform';
import { permissions, username } from './session';
const { api, target } = usePlatform();

const appName = ref('');
const editable = computed(() =>
    permissions.value.includes(panel.id + '.manage.brand.edit'),
);
const busy = ref(false);
const draft = ref<Brand>();
const error = ref('');
const factor = ref(false);
const otp = ref('');
const password = ref('');
const reason = ref('');
const success = ref('');
const texts = computed(
    () =>
        [
            [
                'brand',
                tr('business.brandName'),
                tr('business.leaveBlankForTheDefaultName'),
                32,
                48,
            ],
            [
                'title',
                tr('business.loginHeading'),
                tr('business.leaveBlankForTheDefaultHeading'),
                48,
                64,
            ],
            [
                'subtitle',
                tr('business.loginSubtitle'),
                tr('business.leaveBlankForTheDefaultSubtitle'),
                120,
                160,
            ],
        ] as const,
);
function legacyFields(translations: Record<string, BrandText>) {
    return Object.fromEntries(
        languages.flatMap(([code, language]) =>
            language.legacy === undefined
                ? []
                : texts.value.map(([key]) => [
                      key + language.legacy,
                      translations[code]?.[key] ?? '',
                  ]),
        ),
    );
}
const modes = computed(
    () =>
        [
            ['initials', tr('business.brandInitials')],
            ['payment', tr('business.paymentIcon')],
            ['custom', tr('business.customUpload')],
        ] as const,
);
const previewName = computed(
    () =>
        (draft.value && localizedBrand(draft.value, 'brand')) ||
        loginName.value,
);
const previewColor = computed(() =>
    draft.value?.color === branding.value.color
        ? preferences.theme.colorPrimary
        : draft.value?.color || '',
);
const assets = computed(
    () =>
        [
            ['logo', tr('business.brandLogo'), 512],
            ['favicon', tr('business.favicon'), 256],
            ['hero', tr('business.loginIllustration'), 1600],
        ] as const,
);
async function read() {
    error.value =
        success.value =
        password.value =
        otp.value =
        reason.value =
            '';
    busy.value = true;
    try {
        const [data, status] = await Promise.all([
            api<Brand & { app_name: string }>('manage/brand/read'),
            api<{ enabled: boolean }>('security/status'),
        ]);
        const { app_name, ...fields } = data;
        appName.value = app_name;
        draft.value = fields;
        factor.value = status.enabled;
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(read);
async function pick(
    event: Event,
    key: 'favicon' | 'hero' | 'logo',
    limit: number,
) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file || !draft.value) return;
    error.value = success.value = '';
    busy.value = true;
    try {
        if (
            !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
            file.size > 5 * 1024 * 1024
        )
            throw new Error(tr('business.chooseAPNGJPEGOrWebP'));
        const img = await createImageBitmap(file);
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d')!;
        let ratio = Math.min(1, limit / Math.max(img.width, img.height));
        try {
            while (ratio * Math.max(img.width, img.height) >= 1) {
                canvas.width = Math.max(1, Math.round(img.width * ratio));
                canvas.height = Math.max(1, Math.round(img.height * ratio));
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                const data = canvas.toDataURL(
                    file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png',
                    0.88,
                );
                if (data.length < (key === 'hero' ? 640_000 : 125_000)) {
                    draft.value[key] = data;
                    return;
                }
                ratio *= 0.8;
            }
            throw new Error(tr('business.chooseASmallerImage'));
        } finally {
            img.close();
        }
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
async function save() {
    if (busy.value || !editable.value || !draft.value) return;
    error.value = success.value = '';
    busy.value = true;
    try {
        if (draft.value.logo_mode === 'custom' && !draft.value.logo)
            throw new Error(tr('business.uploadALogoFirst'));
        const data = await api<Brand>('manage/brand/edit', {
            ...draft.value,
            ...legacyFields(draft.value.translations ?? {}),
            login: username.value,
            password: password.value,
            reason: reason.value,
            ...(factor.value ? { otp: otp.value } : {}),
        });
        draft.value = structuredClone(data);
        if (!target || target.id === panel.id) await refreshBrand(data);
        success.value = tr('business.brandUpdated');
        reason.value = '';
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
        password.value = otp.value = '';
    }
}
</script>
<template>
    <section class="card-box grid gap-5 p-6">
        <header class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">
                    {{ tr('business.brandSettings') }}
                </h2>
                <p class="text-muted-foreground mt-1">
                    {{ tr('business.application') }} {{ appName }} /
                    {{ loginName }} ({{ target?.id ?? panel.id }})
                    {{ tr('business.brandingIsPublicBeforeSignIn') }}
                </p>
            </div>
            <Button :disabled="busy" @click="read">
                {{ tr('business.reload') }}
            </Button>
        </header>
        <Alert v-if="error" type="error" show-icon :message="error" />
        <Alert v-if="success" type="success" show-icon :message="success" />
        <form v-if="draft" @submit.prevent="save">
            <fieldset :disabled="!editable || busy" class="grid gap-5">
                <div
                    v-if="draft.translations"
                    class="grid gap-4 md:grid-cols-2"
                >
                    <template
                        v-for="[k, name, hint, max, extended] in texts"
                        :key="k"
                    >
                        <label
                            v-for="[code, language] in languages"
                            :key="code"
                        >
                            {{ name }} · {{ language.label }}
                            <Input
                                v-if="draft.translations[code]"
                                v-model:value="draft.translations[code]![k]"
                                :placeholder="hint"
                                :maxlength="
                                    language.legacy === '' ? max : extended
                                "
                                :required="
                                    k === 'brand' && language.legacy === ''
                                "
                            />
                        </label>
                    </template>
                </div>
                <label class="flex items-center gap-3">
                    {{ tr('business.defaultThemeColor') }}
                    <input
                        type="color"
                        v-model="draft.color"
                        class="cursor-pointer"
                    />
                    {{ draft.color }}
                </label>

                <section class="grid gap-4 border-t pt-5">
                    <h3 class="font-medium">{{ tr('business.logoStyle') }}</h3>
                    <div class="grid gap-3 md:grid-cols-3">
                        <button
                            v-for="[key, label] in modes"
                            :key="key"
                            type="button"
                            :aria-pressed="draft.logo_mode === key"
                            class="flex items-center gap-3 rounded-lg border p-4 text-left"
                            :class="
                                draft.logo_mode === key
                                    ? 'border-primary bg-primary/5 text-primary'
                                    : 'hover:bg-muted'
                            "
                            @click="draft.logo_mode = key"
                        >
                            <img
                                v-if="key !== 'custom' || draft.logo"
                                :src="
                                    makeLogo(
                                        { ...draft, logo_mode: key },
                                        previewName,
                                        previewColor,
                                    )
                                "
                                class="size-11 object-contain"
                                alt=""
                            />
                            <span
                                v-else
                                class="grid size-11 place-items-center rounded-lg border border-dashed text-xl"
                            >
                                ＋
                            </span>

                            {{ label }}
                        </button>
                    </div>
                    <div
                        v-if="draft.logo_mode !== 'custom'"
                        class="flex flex-wrap items-center gap-5"
                    >
                        <label
                            v-if="draft.logo_mode === 'initials'"
                            class="flex items-center gap-3"
                        >
                            {{ tr('business.logoText') }}
                            <Input
                                style="width: 150px"
                                v-model:value.trim="draft.logo_text"
                                :maxlength="3"
                                :placeholder="
                                    tr('business.auto') + initials(previewName)
                                "
                            />
                        </label>
                        <label class="flex items-center gap-2">
                            <input
                                type="checkbox"
                                :checked="!draft.logo_color"
                                @change="
                                    draft.logo_color = draft.logo_color
                                        ? ''
                                        : draft.color
                                "
                            />
                            {{ tr('business.useThemeColor') }}
                        </label>

                        <label
                            v-if="draft.logo_color"
                            class="flex items-center gap-2"
                        >
                            {{ tr('business.customColor') }}
                            <input type="color" v-model="draft.logo_color" />
                            {{ draft.logo_color }}
                        </label>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ tr('business.enter13LettersOrDigits') }}
                    </p>
                </section>
                <div
                    class="grid gap-4"
                    :class="
                        draft.logo_mode === 'custom'
                            ? 'lg:grid-cols-3'
                            : 'lg:grid-cols-2'
                    "
                >
                    <div
                        v-for="[key, name, limit] in assets.filter(
                            ([key]) =>
                                key !== 'logo' || draft?.logo_mode === 'custom',
                        )"
                        :key="key"
                        class="min-w-0 rounded-lg border p-4"
                    >
                        <div class="flex items-center justify-between">
                            {{ name }}
                            <button
                                v-if="draft[key]"
                                type="button"
                                class="text-primary text-xs"
                                @click="draft[key] = ''"
                            >
                                {{ tr('business.restoreDefault') }}
                            </button>
                        </div>
                        <label
                            class="mt-3 flex h-24 cursor-pointer items-center justify-center rounded-md bg-muted text-muted-foreground"
                        >
                            <img
                                v-if="draft[key]"
                                :src="draft[key]"
                                class="h-20 max-w-full object-contain"
                                :alt="name"
                            />
                            <span v-else>{{ tr('business.chooseImage') }}</span>
                            <input
                                type="file"
                                :aria-label="name"
                                class="sr-only"
                                accept="image/png,image/jpeg,image/webp"
                                @change="pick($event, key, limit)"
                            />
                        </label>
                    </div>
                </div>
                <p class="text-muted-foreground text-xs">
                    {{ tr('business.pngJPEGOrWebPUpTo') }}
                </p>
                <template v-if="editable">
                    <div class="grid gap-4 border-t pt-5 md:grid-cols-2">
                        <label>
                            {{ tr('business.reasonForChange') }}
                            <Input
                                required
                                v-model:value.trim="reason"
                                :maxlength="64"
                                :placeholder="
                                    tr('business.exampleUpdateLoginBranding')
                                "
                            />
                        </label>
                        <label>
                            {{ tr('business.accountPassword') }}
                            <InputPassword
                                required
                                autocomplete="current-password"
                                v-model:value="password"
                            />
                        </label>
                        <label v-if="factor">
                            {{ tr('business.googleAuthenticatorCode') }}
                            <Input
                                required
                                autocomplete="one-time-code"
                                :maxlength="6"
                                v-model:value="otp"
                            />
                        </label>
                    </div>
                    <div class="flex items-center gap-4">
                        <Button
                            type="primary"
                            html-type="submit"
                            :loading="busy"
                        >
                            {{ tr('business.saveBranding') }}
                        </Button>
                        <span v-if="error" class="text-destructive">
                            {{ error }}
                        </span>
                        <span v-if="success" class="text-primary">
                            {{ success }}
                        </span>
                    </div>
                </template>
            </fieldset>
        </form>
    </section>
</template>
<style scoped>
label:not(.flex) {
    display: grid;
    gap: 7px;
    min-width: 0;
}

fieldset {
    min-width: 0;
}
</style>
