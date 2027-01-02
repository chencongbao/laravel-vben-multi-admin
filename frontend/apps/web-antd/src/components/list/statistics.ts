import { ref } from 'vue';
export type Source = { kind: string; url: string };
export function useStatistics() {
    const source = ref<Source>();
    function publish(kind: string, url: string, paging = false) {
        const [path = '', search] = url.split('?');
        const params = new URLSearchParams(search);
        params.delete('page');
        params.delete('page_size');
        const normalized = params.size > 0 ? path + '?' + params : path;
        if (!paging || source.value?.url !== normalized)
            source.value = { kind, url: normalized };
    }
    return { source, publish };
}
