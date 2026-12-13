const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const Decimal = require('../../resources/plugins/decimal.min.js');

const context = vm.createContext({Decimal});
vm.runInContext(fs.readFileSync(path.join(__dirname, '../../public/js/functions.js'), 'utf8'), context);
const round = (amount, method) => JSON.parse(JSON.stringify(context.__round(amount, method)));

test('rounds to nearest with the selected midpoint rule', () => {
    assert.deepEqual(round('10.15', '0.1:half_floor'), {number: 10.1, diff: -0.05});
    assert.deepEqual(round('10.16', '0.1:half_floor'), {number: 10.2, diff: 0.04});
    assert.deepEqual(round('10.15', '0.1'), {number: 10.2, diff: 0.05});
    assert.deepEqual(round('-10.15', '0.1:half_floor'), {number: -10.2, diff: -0.05});
    for (const increment of ['0.01', '0.05', '0.1', '0.25', '0.5', '1', '5', '10']) {
        const half = new Decimal(10).plus(new Decimal(increment).div(2));
        assert.equal(round(half, increment + ':half_floor').number, 10);
        assert.equal(round(half, increment).number, new Decimal(10).plus(increment).toNumber());
    }
});

test('supports up and down at every increment, including negative values', () => {
    for (const increment of ['0.01', '0.05', '0.1', '0.25', '0.5', '1', '5', '10']) {
        const value = new Decimal(10).plus(new Decimal(increment).div(3));
        assert.equal(round(value, increment + ':floor').number, 10);
        assert.equal(round(value, increment + ':ceil').number, new Decimal(10).plus(increment).toNumber());
        assert.equal(round(10, increment + ':ceil').number, 10);
    }
    assert.equal(round('-10.16', '0.1:floor').number, -10.2);
    assert.equal(round('-10.16', '0.1:ceil').number, -10.1);
    assert.deepEqual(round('10.16', ''), {number: 10.16, diff: 0});
    assert.deepEqual(round('10.16', '0.1:invalid'), {number: 10.16, diff: 0});
});

test('decimal calculations retain an exact halfway subtotal', () => {
    const subtotal = new Decimal('0.10').plus('0.05');
    assert.deepEqual(round(subtotal, '0.1:half_floor'), {number: 0.1, diff: -0.05});
});
