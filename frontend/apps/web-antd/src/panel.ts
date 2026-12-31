import { makeLogo, themeColor } from "./brandLogo";
import { computed, ref } from "vue";
import { preferences } from "@vben/preferences";
type Panel = {
    id: string;
    name: string;
    path: string;
    api_prefix: string;
    color?: string;
    brand?: string;
    logo?: string;
    login_captcha?: boolean;
};
const raw = document.querySelector<HTMLMetaElement>('meta[name="panel"]')?.content;
if (!raw) throw new Error("请通过后台入口访问");
export const panel = JSON.parse(raw) as Panel;
const path = location.pathname;
if (path !== panel.path && !path.startsWith(panel.path + "/")) throw new Error("入口配置不一致");

export const base = panel.path;
export type Brand = Record<
    | "version"
    | "brand"
    | "brand_en"
    | "title"
    | "title_en"
    | "subtitle"
    | "subtitle_en"
    | "logo_mode"
    | "logo_text"
    | "logo_color"
    | "logo"
    | "hero"
    | "favicon"
    | "color",
    string
>;
export const branding = ref<Brand>({
    brand: panel.brand || panel.name,
    brand_en: "",
    color: panel.color || "#3457d5",
    logo_mode: "initials",
    logo_text: "",
    logo_color: "",
    logo: "",
    hero: "",
    favicon: "",
    title: "",
    title_en: "",
    subtitle: "",
    subtitle_en: "",
    version: "",
});

export const brandName = computed(
    () =>
        (preferences.app.locale === "en-US" && branding.value.brand_en) ||
        (preferences.app.locale === "en-US" && branding.value.brand === "总后台"
            ? "Admin"
            : branding.value.brand),
);
export const accent = computed(() =>
    themeColor(preferences.theme.colorPrimary || branding.value.color),
);
export const logo = computed(() => makeLogo(branding.value, brandName.value, accent.value));
