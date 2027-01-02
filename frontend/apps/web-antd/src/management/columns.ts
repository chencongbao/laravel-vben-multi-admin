import type { Resource } from './types';

import { $t } from '@vben/locales';
export const managementColumns = (resource: Resource, nameLabel: string) => [
    ...(['menus', 'permissions'].includes(resource)
        ? [{ title: $t('business.recordId'), key: 'id' }]
        : []),
    {
        title: nameLabel,
        key: 'label',
        width: resource === 'users' ? 175 : undefined,
    },
    {
        title: {
            users: $t('business.username'),
            roles: $t('business.roleCode'),
            permissions: $t('business.permissionID'),
            menus: $t('business.pagePath'),
        }[resource],
        key: 'code',
    },
    {
        title:
            resource === 'menus'
                ? $t('business.visibility')
                : $t('business.status'),
        key: 'state',
        width: 110,
    },
    {
        title: {
            users: $t('business.role'),
            roles: $t('business.grants'),
            permissions: $t('business.scope'),
            menus: $t('business.orderPermission'),
        }[resource],
        key: 'info',
    },
    ...(resource === 'users'
        ? [
              {
                  title: $t('business.loginWhiteIp'),
                  key: 'ip_count',
                  width: 165,
              },
              { title: $t('business.email'), key: 'email', width: 245 },
          ]
        : []),
    {
        title: $t('business.actions'),
        key: 'actions',
    },
];
