import { computed } from "vue";
import { preferences } from "@vben/preferences";
import { panel } from "./panel";
export const english = computed(() => preferences.app.locale === "en-US");
export const loginName = computed(() =>
    english.value && panel.name === "总后台" ? "Admin" : panel.name,
);
export const loginTitle = computed(() =>
    english.value ? "Sign in to " + loginName.value : "登录" + loginName.value,
);
