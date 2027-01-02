import type { PanelApi } from './latestRead';

import { onBeforeUnmount, onDeactivated, ref } from 'vue';

import { createLatestRead } from './latestRead';
export function useListRead(api: PanelApi) {
    const requests = createLatestRead(api);
    onBeforeUnmount(requests.cancel);
    onDeactivated(requests.cancel);
    return {
        ...requests,
        page: ref(1),
        size: ref(20),
        total: ref(0),
        blocked: ref(false),
    };
}
