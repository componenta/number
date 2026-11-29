import { writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

function generateMixedOracle() {
    const frac = (kind, value) => {
        if (kind === 'int') return [BigInt(value), 1n, BigInt(value) < 0n];
        const bits = BigInt('0x' + value);
        const negative = (bits >> 63n) !== 0n;
        const e = Number((bits >> 52n) & 2047n);
        let m = (bits & ((1n << 52n) - 1n)) | (e ? 1n << 52n : 0n);
        if (negative) m = -m;
        const shift = e ? e - 1075 : -1074;
        return shift >= 0 ? [m << BigInt(shift), 1n, negative] : [m, 1n << BigInt(-shift), negative];
    };
    const abs = x => x < 0n ? -x : x;
    const hex = x => x.toString(16).padStart(16, '0');
    const length = x => x.toString(2).length;
    const round = (n, d, zeroSign) => {
        if (d < 0n) { n = -n; d = -d; }
        const sign = (n < 0n || (n === 0n && zeroSign)) ? 1n << 63n : 0n;
        n = abs(n);
        if (!n) return hex(sign);
        let e = length(n) - length(d);
        if (e >= 0 ? n < (d << BigInt(e)) : (n << BigInt(-e)) < d) --e;
        if (e > 1023) return 'overflow';
        if (e < -1075) return hex(sign);
        let scale = Math.max(-1074, e - 52);
        if (scale >= 0) d <<= BigInt(scale); else n <<= BigInt(-scale);
        let q = n / d;
        const rem = n % d;
        if (rem * 2n > d || (rem * 2n === d && q % 2n !== 0n)) ++q;
        if (q === 1n << 53n) { q >>= 1n; ++scale; }
        if (q < 1n << 52n) return hex(sign | q);
        const biased = scale + 1075;
        if (biased >= 2047) return 'overflow';
        return hex(sign | (BigInt(biased) << 52n) | (q - (1n << 52n)));
    };
    const expected = (method, a, b) => {
        const [an, ad, as] = frac(...a), [bn, bd, bs] = frac(...b);
        switch (method) {
            case 'add': return round(an * bd + bn * ad, ad * bd, false);
            case 'subtract': return round(an * bd - bn * ad, ad * bd, false);
            case 'multiply': return round(an * bn, ad * bd, as !== bs);
            case 'divide': return bn === 0n ? 'division_by_zero' : round(an * bd, ad * bn, as !== bs);
            case 'remainder': {
                if (!bn) return 'division_by_zero';
                const q = an * bd / (ad * bn);
                return round(an * bd - q * bn * ad, ad * bd, as);
            }
            default: throw Error('Unknown operation');
        }
    };
    let state = 0x56bc1049;
    const next = () => {
        state ^= state << 13; state ^= state >>> 17; state ^= state << 5;
        return state >>> 0;
    };
    const rand64 = () => (BigInt(next()) << 32n) | BigInt(next());
    const fixedFloats = [
        '0000000000000000', '8000000000000000', '0000000000000001', '8000000000000001',
        '0010000000000000', '3cb0000000000000', '3fe0000000000000', 'bfe0000000000000',
        '3ff0000000000000', 'bff0000000000000', '4008000000000000', 'c008000000000000',
        '4340000000000000', 'c340000000000000', '43e0000000000000', 'c3e0000000000000',
        '7fefffffffffffff', 'ffefffffffffffff', '3fd5555555555555', 'c1e0000000000000',
    ];
    const out = {};
    for (const width of [32, 64]) {
        const max = (1n << BigInt(width - 1)) - 1n, min = -max - 1n;
        const ints = [1n, -1n, 3n, -3n, max, max-1n, min, min+1n, 123456789n, -123456789n];
        if (width === 64) ints.push(9007199254740991n, 9007199254740992n, 9007199254740993n, -9007199254740993n,
            18014398509481987n, -18014398509481987n, 1000000000000000128n, 1000000000000000001n);
        const rows = [];
        const append = (method,a,b) => rows.push([method,...a,...b,expected(method,a,b)]);
        const pair = (integer, floating) => {
            const a = ['int', String(integer)], b = ['float', floating];
            for (const method of ['add', 'subtract', 'multiply', 'divide', 'remainder']) {
                append(method, a, b);
                append(method, b, a);
            }
        };
        for (let i = 0; i < fixedFloats.length; ++i) pair(ints[i % ints.length], fixedFloats[i]);
        for (let i = 0; i < 20; ++i) {
            let n = rand64() & max;
            if (!n) n = 1n;
            if (i % 2) n = -n;
            let bits = rand64();
            if (((bits >> 52n) & 2047n) === 2047n) bits ^= 1n << 52n;
            pair(n, hex(bits));
        }
        for (const n of ints) for (const d of [3n, -7n, max, min+1n]) append('divide', ['int',String(n)], ['int',String(d)]);
        out[width] = rows;
    }
    return {generator:'Independent BigInt rational binary64 oracle; seed 0x56bc1049', widths:out};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/mixed-arithmetic-oracle.json', import.meta.url)), JSON.stringify(generateMixedOracle()) + '\n');
