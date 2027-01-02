import assert from 'node:assert/strict';
import {
    mkdirSync,
    mkdtempSync,
    rmSync,
    writeFileSync,
    symlinkSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { readExtension } from '../apps/web-antd/panel-extension.mjs';
import { pageFor } from '../apps/web-antd/src/panelRoutes.ts';

test('bundle selects one workspace and rejects traversal, duplicates, reserved paths and symlinks', (t) => {
    const root = mkdtempSync(join(tmpdir(), 'vma-'));
    t.after(() => rmSync(root, { recursive: true, force: true }));
    for (const id of ['one', 'two']) {
        mkdirSync(join(root, id, 'views'), { recursive: true });
        writeFileSync(join(root, id, 'views', 'Orders.vue'), id);
        mkdirSync(join(root, id, 'locales/en-US'), { recursive: true });
        writeFileSync(
            join(root, id, 'locales/en-US/pages.json'),
            JSON.stringify({ orders: id }),
        );
    }
    const route = {
        path: 'orders',
        view: 'Orders.vue',
        permission: 'business.orders.read',
    };
    const save = (rows) =>
        writeFileSync(join(root, 'one', 'router.json'), JSON.stringify(rows));
    const read = () => readExtension(root, 'one', ['en-US']);
    save([route]);
    assert.throws(
        () => read().guard(join(root, 'two', 'views', 'Orders.vue') + '?vue'),
        /Foreign panel/,
    );
    assert.doesNotThrow(() =>
        read().guard(join(root, 'one', 'views', 'Orders.vue')),
    );
    assert.equal(read().locales['en-US'].pages.orders, 'one');
    assert.ok(read().code.includes('/one/views/Orders.vue'));
    assert.ok(!read().code.includes('/two/'));
    for (const rows of [
        [route, route],
        [{ ...route, path: 'login' }],
        [{ ...route, view: '../two/views/Orders.vue' }],
        [{ ...route, permission: '' }],
    ]) {
        save(rows);
        assert.throws(read);
    }
    symlinkSync(
        join(root, 'two', 'views', 'Orders.vue'),
        join(root, 'one', 'views', 'Other.vue'),
    );
    save([{ ...route, view: 'Other.vue' }]);
    assert.throws(read);
});
test('menu extensions require current panel grants and enabled extensions', () => {
    const page = {
        path: 'orders',
        permission: 'orders.read',
        load: async () => ({ default: {} }),
    };
    const lookup = (codes, enabled = true) =>
        pageFor([page], '/shop/orders', '/shop', 'shop', codes, enabled);
    assert.equal(lookup(['shop.orders.read']), page);
    assert.equal(lookup(['admin.orders.read']), false);
    assert.equal(lookup([]), false);
    assert.equal(lookup(['shop.orders.read'], false), false);
    assert.equal(
        pageFor([page], '/other/orders', '/shop', 'shop', [], true),
        false,
    );
    assert.equal(
        pageFor([], '/shop/legacy', '/shop', 'shop', [], true),
        undefined,
    );
});
test('workspace falls back without authorizing protected views', () => {
    const builtin = { path: 'workspace' };
    assert.equal(
        pageFor([builtin], '/shop/workspace', '/shop', 'shop', [], true),
        builtin,
    );
    assert.equal(
        pageFor(
            [{ path: 'orders' }],
            '/shop/orders',
            '/shop',
            'shop',
            [],
            true,
        ),
        false,
    );
    const page = { path: 'workspace', permission: 'reports.read' };
    const lookup = (grants) =>
        pageFor([page], '/shop/workspace', '/shop', 'shop', grants, true);
    assert.equal(lookup([]), undefined);
    assert.equal(lookup(['admin.reports.read']), undefined);
    assert.equal(lookup(['shop.reports.read']), page);
});
