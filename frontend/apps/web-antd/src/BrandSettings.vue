<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { Alert, Button, Input, InputPassword } from "ant-design-vue";
import { api, permissions, username } from "./session";
import { panel, branding, type Brand } from "./panel";
import { makeLogo, initials } from "./brandLogo";
import { preferences } from "@vben/preferences";
import { applyBrand } from "./branding";
const appName = ref("");
const editable = computed(() => permissions.value.includes(panel.id + ".manage.brand.edit"));
const draft = ref<Brand>(),
    busy = ref(false),
    error = ref(""),
    success = ref(""),
    password = ref(""),
    otp = ref(""),
    factor = ref(false),
    reason = ref("");
const texts = [
    ["brand", "品牌名称", "中文或默认名称", 32],
    ["brand_en", "英文品牌名称", "留空沿用默认名称", 48],
    ["title", "登录页主标题", "留空使用默认标题", 48],
    ["title_en", "英文主标题", "留空沿用默认标题", 64],
    ["subtitle", "登录页副标题", "简要介绍后台用途", 120],
    ["subtitle_en", "英文副标题", "留空沿用默认副标题", 160],
] as const;
const modes = [
    ["initials", "动态首字母"],
    ["payment", "统一支付图标"],
    ["custom", "自定义上传"],
] as const;
const previewName = computed(
    () =>
        (draft.value &&
            ((preferences.app.locale === "en-US" && draft.value.brand_en) || draft.value.brand)) ||
        panel.name,
);
const previewColor = computed(() =>
    draft.value?.color === branding.value.color
        ? preferences.theme.colorPrimary
        : draft.value?.color || "",
);
const assets = [
    ["logo", "品牌 Logo", 512],
    ["favicon", "浏览器图标", 256],
    ["hero", "登录页宣传图", 1600],
] as const;
async function read() {
    error.value = success.value = password.value = otp.value = reason.value = "";
    busy.value = true;
    try {
        const [data, status] = await Promise.all([
            api<Brand & { app_name: string }>("manage/brand/read"),
            api<{ enabled: boolean }>("security/status"),
        ]);
        const { app_name, ...fields } = data;
        appName.value = app_name;
        draft.value = fields;
        factor.value = status.enabled;
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(read);
async function pick(event: Event, key: "logo" | "favicon" | "hero", limit: number) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = "";
    if (!file || !draft.value) return;
    error.value = success.value = "";
    busy.value = true;
    try {
        if (
            !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
            file.size > 5 * 1024 * 1024
        )
            throw Error("请选择 5 MB 内的 PNG、JPEG 或 WebP 图片");
        const img = await createImageBitmap(file);
        const canvas = document.createElement("canvas");
        const ctx = canvas.getContext("2d")!;
        let ratio = Math.min(1, limit / Math.max(img.width, img.height));
        try {
            while (ratio * Math.max(img.width, img.height) >= 1) {
                canvas.width = Math.max(1, Math.round(img.width * ratio));
                canvas.height = Math.max(1, Math.round(img.height * ratio));
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                const data = canvas.toDataURL(
                    file.type === "image/jpeg" ? "image/jpeg" : "image/png",
                    0.88,
                );
                if (data.length < (key === "hero" ? 640000 : 125000)) {
                    draft.value[key] = data;
                    return;
                }
                ratio *= 0.8;
            }
            throw Error("请换用更小的图片");
        } finally {
            img.close();
        }
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
async function save() {
    if (busy.value || !editable.value || !draft.value) return;
    error.value = success.value = "";
    busy.value = true;
    try {
        if (draft.value.logo_mode === "custom" && !draft.value.logo)
            throw Error("请先上传品牌 Logo");
        const data = await api<Brand>("manage/brand/edit", {
            ...draft.value,
            login: username.value,
            password: password.value,
            reason: reason.value,
            ...(factor.value ? { otp: otp.value } : {}),
        });
        draft.value = { ...data };
        applyBrand(data, true);
        success.value = "品牌设置已生效";
        reason.value = "";
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
        password.value = otp.value = "";
    }
}
</script>
<template>
    <section class="card-box grid gap-5 p-6">
        <header class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">品牌设置</h2>
                <p class="text-muted-foreground mt-1">
                    应用 {{ appName }}　/　{{ panel.name }}（{{
                        panel.id
                    }}）　·　品牌内容将在登录前公开展示。
                </p>
            </div>
            <Button :disabled="busy" @click="read">重新加载</Button>
        </header>
        <Alert v-if="error" type="error" show-icon :message="error" />
        <Alert v-if="success" type="success" show-icon :message="success" />
        <form v-if="draft" @submit.prevent="save">
            <fieldset :disabled="!editable || busy" class="grid gap-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <label v-for="[k, name, hint, max] in texts" :key="k"
                        >{{ name
                        }}<Input
                            v-model:value="draft[k]"
                            :placeholder="hint"
                            :maxlength="max"
                            :required="k === 'brand'"
                    /></label>
                </div>
                <label class="flex items-center gap-3"
                    >默认主题色<input type="color" v-model="draft.color" class="cursor-pointer" />
                    {{ draft.color }}</label
                >
                <section class="grid gap-4 border-t pt-5">
                    <h3 class="font-medium">Logo 模式</h3>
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
                                >＋</span
                            >
                            {{ label }}
                        </button>
                    </div>
                    <div
                        v-if="draft.logo_mode !== 'custom'"
                        class="flex flex-wrap items-center gap-5"
                    >
                        <label v-if="draft.logo_mode === 'initials'" class="flex items-center gap-3"
                            >Logo 简称<Input
                                style="width: 150px"
                                v-model:value.trim="draft.logo_text"
                                :maxlength="3"
                                :placeholder="'自动 · ' + initials(previewName)"
                        /></label>
                        <label class="flex items-center gap-2"
                            ><input
                                type="checkbox"
                                :checked="!draft.logo_color"
                                @change="draft.logo_color = draft.logo_color ? '' : draft.color"
                            />跟随主题色</label
                        >
                        <label v-if="draft.logo_color" class="flex items-center gap-2"
                            >独立颜色<input type="color" v-model="draft.logo_color" />{{
                                draft.logo_color
                            }}</label
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        简称留空时按当前语言的品牌名称生成，也可填写 1–3
                        个文字或数字。浏览器图标默认跟随 Logo。
                    </p>
                </section>
                <div
                    class="grid gap-4"
                    :class="draft.logo_mode === 'custom' ? 'lg:grid-cols-3' : 'lg:grid-cols-2'"
                >
                    <div
                        v-for="[key, name, limit] in assets.filter(
                            ([key]) => key !== 'logo' || draft?.logo_mode === 'custom',
                        )"
                        :key="key"
                        class="min-w-0 rounded-lg border p-4"
                    >
                        <div class="flex items-center justify-between">
                            {{ name
                            }}<button
                                v-if="draft[key]"
                                type="button"
                                class="text-primary text-xs"
                                @click="draft[key] = ''"
                            >
                                恢复默认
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
                            <span v-else>＋ 选择图片</span>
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
                    支持 PNG、JPEG、WebP，单张不超过 5 MB。图片会自动缩放，宣传图建议比例为 8∶5。
                </p>
                <template v-if="editable">
                    <div class="grid gap-4 border-t pt-5 md:grid-cols-2">
                        <label
                            >修改原因<Input
                                required
                                v-model:value.trim="reason"
                                :maxlength="64"
                                placeholder="例如 更新登录页品牌"
                        /></label>
                        <label
                            >当前账号密码<InputPassword
                                required
                                autocomplete="current-password"
                                v-model:value="password"
                        /></label>
                        <label v-if="factor"
                            >Google 动态验证码<Input
                                required
                                autocomplete="one-time-code"
                                :maxlength="6"
                                v-model:value="otp"
                        /></label>
                    </div>
                    <div class="flex items-center gap-4">
                        <Button type="primary" html-type="submit" :loading="busy"
                            >保存品牌设置</Button
                        >
                        <span v-if="error" class="text-destructive">{{ error }}</span
                        ><span v-if="success" class="text-primary">{{ success }}</span>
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
