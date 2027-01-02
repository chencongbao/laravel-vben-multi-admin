import { ref } from 'vue';

import { $t } from '@vben/locales';

import { me } from '../session';
export function useAuditFilters() {
    const recordId = ref('');
    const rootOnly = ref('');
    const account = ref('');
    const days = ref(7);
    const result = ref('');
    const trace = ref('');
    const endpoint = ref('');
    const from = ref('');
    const ip = ref('');
    const loginName = ref('');
    const method = ref('');
    const to = ref('');
    const utcNow = () => new Date().toISOString().slice(0, 16);
    function serialize(device: boolean, source?: string) {
        const params = new URLSearchParams();
        if (recordId.value.trim()) params.set('id', recordId.value.trim());
        if (!device) {
            if (rootOnly.value && !source && me.value?.super_admin)
                params.set('root_only', '1');
            if (source) params.set('source', source);
            if (days.value === 0) {
                if (!from.value || !to.value || from.value > to.value)
                    throw new Error($t('business.invalidLogDates'));
                params.set('start_time', from.value.replace('T', ' ') + ':00');
                params.set('end_time', to.value.replace('T', ' ') + ':59');
            } else params.set('days', String(days.value));
            if (loginName.value.trim())
                params.set('username', loginName.value.trim());
            if (ip.value.trim()) params.set('ip', ip.value.trim());
            if (method.value) params.set('method', method.value);
            if (endpoint.value.trim())
                params.set('endpoint', endpoint.value.trim());
            if (result.value) params.set('result', result.value);
            if (account.value.trim())
                params.set('account', account.value.trim());
            if (trace.value.trim()) params.set('trace', trace.value.trim());
        }

        return params.toString();
    }
    function clearFilters() {
        rootOnly.value = '';
        recordId.value = '';
        days.value = 7;
        loginName.value =
            ip.value =
            method.value =
            endpoint.value =
            from.value =
            to.value =
            result.value =
            account.value =
            trace.value =
                '';
    }
    return {
        recordId,
        rootOnly,
        account,
        days,
        result,
        trace,
        endpoint,
        from,
        ip,
        loginName,
        method,
        to,
        utcNow,
        serialize,
        clearFilters,
    };
}
