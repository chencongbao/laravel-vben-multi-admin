<script setup lang="ts">
import { AuthPageLayout } from "@vben/layouts";
import { useRoute } from "vue-router";
import { english } from "./loginLocale";
import { computed, watchEffect } from "vue";
import { loginTitle, loginName } from "./loginLocale";
import { panel, branding, brandName, logo, accent } from "./panel";
import payment from "./payment.svg?raw";
const artwork = computed(() => {
    const label = brandName.value
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;");
    const length = Array.from(brandName.value).reduce(
        (n, c) => n + (c.charCodeAt(0) > 127 ? 22 : 13),
        0,
    );
    const svg = payment
        .replace("THEME_COLOR", () => accent.value)
        .replace("BRAND_ICON", () => logo.value)
        .replace("BRAND_LABEL", () => label)
        .replace(
            'font-size="22"',
            length > 245
                ? 'font-size="22" textLength="245" lengthAdjust="spacingAndGlyphs"'
                : 'font-size="22"',
        );
    return "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
});
const route = useRoute();
watchEffect(() => {
    document.title =
        brandName.value +
        " · " +
        (route.name === "ForgotPassword"
            ? english.value
                ? "Reset password"
                : "找回密码"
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
                    branding.title ||
                    branding.title_en ||
                    branding.subtitle ||
                    branding.subtitle_en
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
                        (english && branding.title_en) ||
                        branding.title ||
                        (panel.id === "admin"
                            ? english
                                ? "Payment Operations"
                                : "支付运营管理中心"
                            : loginName)
                    }}
                </h1>
                <p>
                    {{
                        (english && branding.subtitle_en) ||
                        branding.subtitle ||
                        (panel.id === "admin"
                            ? english
                                ? "Manage merchants, agents and payment security in one place."
                                : "统一管理商户与代理，掌握收付款动态与账户安全。"
                            : "")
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
    text-align: center;
    overflow-wrap: anywhere;
    overflow: auto;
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
    color: color-mix(in srgb, var(--accent) 28%, #060914);
    padding: 58px 24px 30px;
}
.payment img {
    width: min(100%, 740px);
    height: min(39vw, 47vh, 460px);
    object-fit: contain;
    min-height: 0;
}
.eyebrow {
    font:
        700 12px/1.5 Arial,
        sans-serif;
    letter-spacing: 3px;
    color: color-mix(in srgb, var(--accent) 60%, #060914);
    margin-top: 16px;
}
h1 {
    font-size: clamp(26px, 2.35vw, 42px);
    font-weight: 650;
    letter-spacing: 0.04em;
    line-height: 1.4;
    margin: 10px 0;
}
p {
    font-size: clamp(14px, 1.04vw, 18px);
    line-height: 1.8;
    opacity: 0.77;
}
.dark .payment {
    background: radial-gradient(
        ellipse at 48% 40%,
        color-mix(in srgb, var(--accent) 49%, #060914) 0%,
        color-mix(in srgb, var(--accent) 20%, #060914) 47%,
        color-mix(in srgb, var(--accent) 6%, #060914) 90%
    );
    color: color-mix(in srgb, var(--accent) 5%, white);
}
.dark .eyebrow {
    color: color-mix(in srgb, var(--accent) 42%, white);
}
</style>
