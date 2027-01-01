// node --experimental-strip-types --test tests/js/
import assert from 'node:assert/strict';
import { test } from 'node:test';
import axios from 'axios';
import { installIdempotencyKeys } from '../../resources/js/lib/idempotency.ts';

function client(respond) {
    const sent = [];
    const instance = axios.create({
        adapter: async (config) => {
            sent.push(config.headers.get('Idempotency-Key') ?? null);
            await new Promise((resolve) => setTimeout(resolve, 10));

            return respond ? respond(config) : { data: {}, status: 200, statusText: 'OK', headers: {}, config };
        },
    });
    installIdempotencyKeys(instance);

    return { instance, sent };
}

test('overlapping identical writes share one key', async () => {
    const { instance, sent } = client();

    await Promise.all([instance.post('/pay', { id: 1 }), instance.post('/pay', { id: 1 })]);

    assert.equal(sent[0], sent[1]);
    assert.match(sent[0], /^[0-9a-f-]{36}$/);
});

test('a write sent after the first settles is a new operation', async () => {
    const { instance, sent } = client();

    await instance.post('/pay', { id: 1 });
    await instance.post('/pay', { id: 1 });

    assert.notEqual(sent[0], sent[1]);
});

test('different payloads get different keys and reads get none', async () => {
    const { instance, sent } = client();

    await Promise.all([instance.post('/pay', { id: 1 }), instance.post('/pay', { id: 2 }), instance.get('/pay')]);

    assert.notEqual(sent[0], sent[1]);
    assert.equal(sent[2], null);
});

test('a key the caller set is kept', async () => {
    const { instance, sent } = client();

    await instance.post('/pay', {}, { headers: { 'Idempotency-Key': 'caller-key-1' } });

    assert.equal(sent[0], 'caller-key-1');
});

test('a retry after a lost response keeps the key', async () => {
    const { instance, sent } = client(() => Promise.reject(new axios.AxiosError('Network Error')));

    await assert.rejects(instance.post('/lost', {}));
    await assert.rejects(instance.post('/lost', {}));

    assert.equal(sent[0], sent[1]);
    // The 30s grace timers would keep the process alive.
    setImmediate(() => process.exit(0));
});
