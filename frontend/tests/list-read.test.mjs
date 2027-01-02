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
