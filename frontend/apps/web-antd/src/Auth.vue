<script setup lang="ts">
import { computed, watchEffect } from 'vue';
import { useRoute } from 'vue-router';

import { AuthPageLayout } from '@vben/layouts';
import { $t } from '@vben/locales';

import { loginName, loginTitle } from './loginLocale';
import {
    accent,
    branding,
    brandName,
    localizedBrand,
    logo,
    panel,
} from './panel';
import payment from './payment.svg?raw';
const artwork = computed(() => {
    const label = brandName.value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;');
    const length = [...brandName.value].reduce(
        (n, c) => n + (c.codePointAt(0)! > 127 ? 22 : 13),
        0,
    );
    const svg = payment
        .replace('THEME_COLOR', () => accent.value)
        .replace('BRAND_ICON', () => logo.value)
        .replace('BRAND_LABEL', () => label)
        .replace(
            'font-size="22"',
            length > 245
                ? 'font-size="22" textLength="245" lengthAdjust="spacingAndGlyphs"'
                : 'font-size="22"',
        );
    return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
});
const route = useRoute();
watchEffect(() => {
    document.title =
        brandName.value +
        ' · ' +
        (route.name === 'ForgotPassword'
            ? $t('access.forgot')
            : loginTitle.value);
});
</script>
<template>
    <AuthPageLayout
        :app-name="brandName"
        :page-title="loginName"
        :logo="logo"
        :copyright="false"
        :toolbar-list="['color', 'language', 'theme']"
    >
        <template
            v-if="
                panel.id === 'admin' ||
                !!(
                    branding.hero ||
                    localizedBrand(branding, 'title') ||
                    localizedBrand(branding, 'subtitle')
                )
            "
            #illustration
        >
            <section class="payment" :style="{ '--accent': accent }">
                <img :src="branding.hero || artwork" alt="" />
                <div class="eyebrow">
                    {{ brandName }} &nbsp; / &nbsp; {{ panel.id.toUpperCase() }}
                </div>
                <h1>
                    {{
                        localizedBrand(branding, 'title') ||
                        (panel.id === 'admin'
                            ? $t('access.heading')
                            : loginName)
                    }}
                </h1>
                <p>
                    {{
                        localizedBrand(branding, 'subtitle') ||
                        (panel.id === 'admin' ? $t('access.subtitle') : '')
                    }}
                </p>
            </section>
        </template>
    </AuthPageLayout>
</template>
<style scoped>
.payment {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 58px 24px 30px;
    overflow: auto;
    color: color-mix(in srgb, var(--accent) 28%, #060914);
    text-align: center;
    overflow-wrap: anywhere;
    background:
        radial-gradient(
            ellipse at 45% 38%,
            color-mix(in srgb, var(--accent) 2%, white) 0%,
            transparent 54%
        ),
        linear-gradient(
            145deg,
            color-mix(in srgb, var(--accent) 9%, white),
            color-mix(in srgb, var(--accent) 23%, white) 62%,
            color-mix(in srgb, var(--accent) 13%, white)
        );
}

.payment img {
    width: min(100%, 740px);
    height: min(39vw, 47vh, 460px);
    min-height: 0;
    object-fit: contain;
}

.eyebrow {
    margin-top: 16px;
    font:
        700 12px/1.5 Arial,
        sans-serif;
    color: color-mix(in srgb, var(--accent) 60%, #060914);
    letter-spacing: 3px;
}

h1 {
    margin: 10px 0;
    font-size: clamp(26px, 2.35vw, 42px);
    font-weight: 650;
    line-height: 1.4;
    letter-spacing: 0.04em;
}

p {
    font-size: clamp(14px, 1.04vw, 18px);
    line-height: 1.8;
    opacity: 0.77;
}

.dark .payment {
    color: color-mix(in srgb, var(--accent) 5%, white);
    background: radial-gradient(
        ellipse at 48% 40%,
        color-mix(in srgb, var(--accent) 49%, #060914) 0%,
        color-mix(in srgb, var(--accent) 20%, #060914) 47%,
        color-mix(in srgb, var(--accent) 6%, #060914) 90%
    );
}

.dark .eyebrow {
    color: color-mix(in srgb, var(--accent) 42%, white);
}
</style>
