<script setup lang="ts">
import type { PanelApi } from './components/list/latestRead';

import { onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, Button } from 'ant-design-vue';

import { accessDenied } from './components/list/latestRead';
import { useListRead } from './components/list/useListRead';
import SettingsPage from './components/settings/SettingsPage.vue';
import SettingsForm from './SettingsForm.vue';

const props = defineProps<{
    api: PanelApi;
    globalSettings?: boolean;
    grants: string[];
    panel: string;
    resource: 'settings';
}>();
const emit = defineEmits<{ saved: [welcome: string] }>();
type Settings = { welcome: string };

const can = (verb: string) =>
    props.grants.includes(
        [props.panel, 'manage', props.resource, verb].join('.'),
    );
const settings = ref<Settings>({ welcome: '' });
const { begin, blocked } = useListRead(props.api);

const busy = ref(false);
const error = ref('');

const success = ref('');
const version = ref('');
const base = 'manage/' + props.resource + '/';
async function load() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    version.value = '';

    const request = begin();
    try {
        const data = await request.get<{
            items: [Settings];
            version: string;
        }>(base + 'read');
        if (!request.current()) return;
        blocked.value = false;
        settings.value = data.items[0];
        version.value = data.version;
    } catch (error_) {
        if (!request.current()) return;
        blocked.value = accessDenied(error_);
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
function saveSettings(welcome: string) {
    if (!can('edit') || busy.value || !version.value) return;
    settings.value = { welcome };

    void save();
}
async function save() {
    if (busy.value || !version.value) return;
    busy.value = true;
    error.value = success.value = '';
    try {
        await props.api(base + 'edit', {
            ...settings.value,
            version: version.value,
        });
        emit('saved', settings.value.welcome);

        success.value = $t('business.saved');
        busy.value = false;
        await load();
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(() => load());
</script>
<template>
    <SettingsPage
        v-if="resource === 'settings'"
        :title="
            $t(globalSettings ? 'business.generalSettings' : 'menu.settings')
        "
    >
        <template #actions>
            <Button
                :disabled="busy"
                @click="
                    success = '';
                    load();
                "
            >
                {{ $t('business.reload') }}
            </Button>
        </template>
        <Alert v-if="error" type="error" :message="error" show-icon />
        <Alert v-if="success" type="success" :message="success" show-icon />

        <p>
            {{
                $t(
                    globalSettings
                        ? 'menu.globalDefaults'
                        : 'business.appliesToThisPanelAndOrganizationText',
                )
            }}
        </p>
        <SettingsForm
            v-if="version && can('edit')"
            :key="version"
            :welcome="settings.welcome"
            :busy="busy"
            @save="saveSettings"
        />
        <div v-else-if="version" class="fields">
            <p>
                {{ $t('business.dashboardWelcomeMessage') }}&#x3000;{{
                    settings.welcome
                }}
            </p>
        </div>
    </SettingsPage>
</template>
<style scoped>
.fields {
    gap: 18px;
}

p {
    color: hsl(var(--muted-foreground));
}
</style>
