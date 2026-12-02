import assert from 'node:assert/strict';
import { test } from 'node:test';
import { copyButton } from '../../resources/js/copy-button.js';

test('copies the latest element value and reports confirmed success', async () => {
    const written = [];
    let reset;
    const button = copyButton(async (text) => written.push(text), (callback) => {
        reset = callback;
        return 1;
    }, () => {});
    button.$el = { dataset: { copyValue: 'old' } };
    button.$el.dataset.copyValue = 'updated';
    await button.copy();
    assert.deepEqual(written, ['updated']);
    assert.equal(button.copied, true);
    assert.equal(button.failed, false);
    reset();
    assert.equal(button.copied, false);
});

test('clipboard rejection does not falsely claim success', async () => {
    const button = copyButton(async () => { throw new Error('denied'); }, () => 1, () => {});
    button.$el = { dataset: { copyValue: 'secret' } };
    await button.copy();
    assert.equal(button.copied, false);
    assert.equal(button.failed, true);
    assert.equal(button.pending, false);
});

test('empty values are not written to the clipboard', async () => {
    let calls = 0;
    const button = copyButton(async () => { calls++; }, () => 1, () => {});
    button.$el = { dataset: { copyValue: '' } };
    await button.copy();
    assert.equal(calls, 0);
    assert.equal(button.failed, true);
});
