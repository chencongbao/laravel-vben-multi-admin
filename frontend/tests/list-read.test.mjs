import assert from 'node:assert/strict';
import test from 'node:test';
import {
    accessDenied,
    createLatestRead,
} from '../apps/web-antd/src/components/list/latestRead.ts';
test('newer queries and disposal invalidate a late response', async () => {
    const signals = [];
    const client = createLatestRead(async (url, body, signal) => {
        signals.push(signal);
        assert.equal(body, undefined);
        return url;
    });
    const other = createLatestRead(async () => []);
    const isolated = other.begin();
    const first = client.begin();
    const late = first.get('first');
    const second = client.begin();
    assert.equal(await second.get('second'), 'second');
    assert.equal(await late, 'first');
    assert.equal(first.current(), false);
    assert.equal(signals[0].aborted, true);
    assert.equal(second.current(), true);
    client.cancel();
    assert.equal(second.current(), false);
    assert.equal(signals[1].aborted, true);
    assert.equal(isolated.current(), true);
});
test('only access or lock failures pause refresh', () => {
    for (const status of [401, 403, 423])
        assert.equal(accessDenied({ status }), true);
    for (const error of [undefined, null, { status: 503 }, new Error()])
        assert.equal(accessDenied(error), false);
});

test('panel request contract protects query keys and JSON types', async () => {
    const { validRequest } =
        await import('../apps/web-antd/src/requestContract.ts');
    assert.ok(
        validRequest(
            'logs/login?page=1&page_size=20&username=' +
                encodeURIComponent('测试账号'),
        ),
    );
    assert.ok(
        validRequest('manage/users/edit', {
            id: 1,
            active: false,
            login_white_ip: ['::1'],
        }),
    );
    assert.ok(
        validRequest('manage/brand/edit', {
            translations: { 'zh-CN': { title: '品牌' } },
        }),
    );
    for (const url of [
        '../me',
        'logs/login?page=01',
        'logs/login?page=1&%70age=1',
        'me#test',
        'logs/login?page[]=1',
    ]) {
        assert.equal(validRequest(url), false);
    }
    assert.equal(validRequest('manage/users/edit?subject=a', {}), false);
    assert.equal(validRequest('manage/users/edit', { id: Number.NaN }), false);
    assert.equal(
        validRequest('manage/users/edit', {
            ids: [Number.MAX_SAFE_INTEGER + 1],
        }),
        false,
    );
});
