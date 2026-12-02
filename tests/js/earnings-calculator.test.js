import assert from 'node:assert/strict';
import { test } from 'node:test';
import { earningsCalculator } from '../../resources/js/earnings-calculator.js';

test('calculates earnings immediately using local state', () => {
    const calculator = earningsCalculator();
    assert.equal(calculator.estimatedEarnings, 'RM 450');

    calculator.monthlyReferrals = 50;
    calculator.averageOrderValue = 300;
    assert.equal(calculator.estimatedEarnings, 'RM 1,500');
});

test('bounds invalid and out-of-range calculator input', () => {
    const calculator = earningsCalculator();
    calculator.monthlyReferrals = 1000;
    calculator.averageOrderValue = 99999;
    assert.equal(calculator.estimatedEarnings, 'RM 20,000');

    calculator.monthlyReferrals = -100;
    calculator.averageOrderValue = 'invalid';
    assert.equal(calculator.estimatedEarnings, 'RM 13');
});
