import type { Tab } from './types';

import { $t } from '@vben/locales';

import { bt } from '../blacklist';
export const securityColumns = (tab: Tab, source?: string) => {
    if (tab === 'login')
        return [
            { title: bt('actor'), key: 'loginName' },
            { title: $t('business.result'), key: 'status' },
            { title: bt('description'), dataIndex: 'description' },
            { title: bt('ip'), dataIndex: 'ip' },
            { title: bt('time') + ' (UTC)', dataIndex: 'created_at' },
            { title: $t('business.actions'), key: 'actions' },
        ];
    if (tab === 'devices')
        return [
            { title: $t('business.device'), key: 'client' },
            { title: $t('business.account'), dataIndex: 'account' },
            { title: $t('business.network'), dataIndex: 'network' },
            { title: $t('business.signInTime'), dataIndex: 'started' },
            { title: $t('business.lastActive'), dataIndex: 'seen' },
            { title: $t('business.actions'), key: 'actions' },
        ];
    return [
        {
            title: $t('business.time') + ' (UTC)',
            dataIndex: 'created_at',
            width: 175,
        },
        ...(source
            ? [
                  {
                      title: $t('business.logOrganization'),
                      dataIndex: 'organization',
                  },
              ]
            : []),
        {
            title: $t('business.username'),
            key: 'loginName',
            width: 130,
        },
        { title: $t('business.accountID'), key: 'actor', width: 94 },
        {
            title: $t('business.activityDescription'),
            dataIndex: 'description',
            width: 365,
        },
        { title: $t('business.request'), key: 'request' },
        { title: $t('business.result'), key: 'status' },
        { title: $t('business.network'), dataIndex: 'ip' },
        { title: $t('business.latency'), key: 'duration', width: 86 },
        {
            title: $t('business.actions'),
            key: 'actions',
            fixed: 'right' as const,
        },
    ];
};
