#!/usr/bin/env node
// Independent BigInt oracle. Never imports PHP implementation or internal helpers.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

let seed = 0x4c67a29f;
function next() {
    seed ^= seed << 13;
    seed ^= seed >>> 17;
    seed ^= seed << 5;
    return seed >>> 0;
}
function choose(values) { return values[next() % values.length]; }
function between(lo, hi) { return lo + next() % (hi - lo + 1); }
function coefficient(length) {
    let digits = String(between(1, 9));
    for (let i = 1; i < length; ++i) digits += String(between(0, 9));
    return BigInt(digits) * (next() % 2 ? 1n : -1n);
}
function rational(n, e) {
    return e < 0 ? [n, 10n ** BigInt(-e)] : [n * 10n ** BigInt(e), 1n];
}
function parseExpected(n, d, bits) {
    if (n % d !== 0n) return null;
    const value = n / d;
    const min = -(1n << BigInt(bits - 1));
    const max = -min - 1n;
    return value < min || value > max ? null : String(value);
}
function lexeme(n, e) {
    const negative = n < 0n;
    let digits = String(negative ? -n : n);
    const fraction = between(0, Math.min(20, digits.length + 4));
    digits = digits.padStart(fraction, '0');
    let number = fraction === 0 ? digits : digits.slice(0, -fraction) + '.' + digits.slice(-fraction);
    if (next() % 4 === 0) number = '000' + number;
    const exponent = e + fraction;
    const suffix = exponent === 0 && next() % 2 ? '' : choose(['e', 'E']) + (exponent < 0 ? '-' : choose(['+', ''])) + String(Math.abs(exponent)).padStart(choose([1, 3, 5]), '0');
    if (negative) number = '-' + number;
    else if (next() % 3 === 0) number = '+' + number;
    return choose(['', '', ' ', '\t']) + number + suffix + choose(['', '', '\r\n', '\v\f']);
}

const decimal = [];
function appendDecimal(a, ae, b, be) {
    const [an, ad] = rational(a, ae);
    const [bn, bd] = rational(b, be);
    const lhs = an * bd;
    const rhs = bn * ad;
    const order = lhs < rhs ? -1 : lhs > rhs ? 1 : 0;
    const integral = an % ad === 0n;
    const parity = integral ? Number((an / ad) & 1n) : null;
    decimal.push([lexeme(a, ae), lexeme(b, be), order, lhs % rhs === 0n, parity,
        parseExpected(an, ad, 32), parseExpected(an, ad, 64)]);
}
const sizes = [1, 2, 8, 9, 10, 17, 18, 19, 20, 36, 37, 54, 71, 100];
for (let i = 0; i < 420; ++i) {
    const b = coefficient(choose(sizes)) * (2n ** BigInt(between(0, 16))) * (5n ** BigInt(between(0, 12)));
    const be = between(-75, 75);
    let a, ae;
    switch (i % 7) {
        case 0: a = b * coefficient(choose(sizes)); ae = be + between(0, 12); break;
        case 1: a = b * coefficient(choose(sizes)) + 1n; ae = be; break;
        case 2: a = b * 10n ** BigInt(between(0, 20)); ae = be - between(0, 20); break;
        case 3: a = coefficient(choose(sizes)); ae = between(-80, 80); break;
        case 4: a = 0n; ae = between(-80, 80); break;
        case 5: a = coefficient(between(1, 19)); ae = between(-10, 12); break;
        default: a = b; ae = be; break;
    }
    appendDecimal(a, ae, b, be);
}
for (const n of [0n, 1n, -1n, 2147483647n, 2147483648n, -2147483648n, -2147483649n, 9223372036854775807n, 9223372036854775808n, -9223372036854775808n, -9223372036854775809n]) {
    for (const e of [-4, -1, 0, 1, 4]) appendDecimal(n, e, 3n, 0);
}

const rounding = {};
const modes = ['HalfAwayFromZero', 'HalfTowardsZero', 'HalfEven', 'HalfOdd', 'TowardsZero', 'AwayFromZero', 'NegativeInfinity', 'PositiveInfinity'];
function expectedRound(n, precision, mode, min, max) {
    if (precision >= 0 || n === 0n) return String(n);
    const step = 10n ** BigInt(-precision);
    const negative = n < 0n;
    const absolute = negative ? -n : n;
    let q = absolute / step;
    const r = absolute % step;
    if (r !== 0n) {
        let increment;
        switch (mode) {
            case 'TowardsZero': increment = false; break;
            case 'AwayFromZero': increment = true; break;
            case 'NegativeInfinity': increment = negative; break;
            case 'PositiveInfinity': increment = !negative; break;
            case 'HalfAwayFromZero': increment = 2n * r >= step; break;
            case 'HalfTowardsZero': increment = 2n * r > step; break;
            case 'HalfEven': increment = 2n * r > step || 2n * r === step && (q & 1n) === 1n; break;
            case 'HalfOdd': increment = 2n * r > step || 2n * r === step && (q & 1n) === 0n; break;
        }
        if (increment) ++q;
    }
    const result = q * step * (negative ? -1n : 1n);
    return result < min || result > max ? null : String(result);
}
const percentage = {};
function decimalFraction(text) {
    const [significand, exponentText = '0'] = text.split(/[eE]/);
    const [whole, fraction = ''] = significand.split('.');
    return rational(BigInt(whole + fraction), Number(exponentText) - fraction.length);
}
for (const bits of [32, 64]) {
    const min = -(1n << BigInt(bits - 1));
    const max = -min - 1n;
    rounding[bits] = [];
    percentage[bits] = [];
    for (const n of [min, min + 1n, -125n, -15n, -1n, 0n, 1n, 15n, 125n, max - 1n, max]) {
        for (const p of [-24, -19, -10, -3, -2, -1, 0, 1]) {
            for (const mode of modes) rounding[bits].push([String(n), p, mode, expectedRound(n, p, mode, min, max)]);
        }
    }
    for (let i = 0; i < 240; ++i) {
        let n = BigInt.asIntN(bits, (BigInt(next()) << 32n) | BigInt(next()));
        const p = between(-24, 2);
        const mode = choose(modes);
        if (p < 0 && i % 3 === 0) {
            const step = 10n ** BigInt(-p);
            const tied = (n / step) * step + (step / 2n) * (n < 0n ? -1n : 1n);
            if (tied >= min && tied <= max) n = tied;
        }
        rounding[bits].push([String(n), p, mode, expectedRound(n, p, mode, min, max)]);
    }

    const rates = ['0','100','1','99','0.1','0.09999999999999999','0.10000000000000002','1.23','1.2299999999999998','2.9','2.8999999999999995','29.5','29.499999999999996','99.99999999999999','1.23456789012345','1e-16','2e-17','5e-324','2.2250738585072014e-308','0.0001','0.00009999999999999999'];
    const counts = [0n, 1n, 9n, 10n, 99n, 100n, 999n, 1000n, 10000n, max, max - 1n, max / 2n, max / 100n];
    function appendPercentage(count, rate) {
        const canonical = Number(rate).toString();
        const [n, d] = decimalFraction(canonical);
        percentage[bits].push([String(count), canonical, String(count * n / (d * 100n))]);
    }
    for (const count of counts) for (const rate of rates) appendPercentage(count, rate);
    for (let i = 0; i < 200; ++i) {
        const count = ((BigInt(next()) << 32n) | BigInt(next())) & max;
        const rate = String(between(1, 999999999) / 10000000);
        appendPercentage(count, rate);
    }
}
const result = {generator:'tools/generate_numeric_oracle.mjs; independent BigInt oracle, seed 0x4c67a29f', decimal, rounding, percentage};
const path = fileURLToPath(new URL('../tests/Fixtures/extended-numeric-oracle.json', import.meta.url));
writeFileSync(path, JSON.stringify(result) + '\n');
