import { watch } from "vue";
import { updatePreferences } from "@vben/preferences";
import { panel, branding, brandName, logo, type Brand } from "./panel";
const channel =
    typeof BroadcastChannel === "undefined"
        ? null
        : new BroadcastChannel("vma-brand-" + panel.path);
let generation = 0;
export function applyBrand(data: Brand, publish = false) {
    generation++;
    const key = "vma-brand-color:" + panel.path;
    if (branding.value.color !== data.color || !branding.value.version) {
        try {
            if (
                (branding.value.version && branding.value.color !== data.color) ||
                localStorage.getItem(key) !== data.color
            ) {
                updatePreferences({ theme: { colorPrimary: data.color } });
                localStorage.setItem(key, data.color);
            }
        } catch {
            updatePreferences({ theme: { colorPrimary: data.color } });
        }
    }
    branding.value = data;
    if (publish) channel?.postMessage("refresh");
}
async function load() {
    const current = ++generation;
    try {
        const res = await fetch(panel.api_prefix + "/branding", {
            credentials: "omit",
            redirect: "error",
            cache: "no-cache",
            signal: AbortSignal.timeout(5000),
        });
        if (!res.ok) return;
        const data: Brand = await res.json();
        if (current === generation && data.version !== branding.value.version) applyBrand(data);
    } catch {
        /* Keep the existing brand when offline. */
    }
}
export async function startBrand() {
    await load();
    watch(
        [logo, () => branding.value.favicon],
        () => {
            const icon =
                document.querySelector<HTMLLinkElement>('link[rel="icon"]') ||
                document.createElement("link");
            icon.rel = "icon";
            icon.href = branding.value.favicon || logo.value;
            document.head.append(icon);
        },
        { immediate: true },
    );
    watch(brandName, (name, old) => {
        if (document.title.endsWith(" · " + old))
            document.title = document.title.slice(0, -old.length) + name;
    });
    watch(
        [brandName, logo],
        ([name, source]) =>
            updatePreferences({ app: { name, defaultAvatar: source }, logo: { source } }),
        { immediate: true },
    );
    channel?.addEventListener("message", load);
    window.addEventListener("focus", load);
    setInterval(() => {
        if (!document.hidden) void load();
    }, 30000);
}
