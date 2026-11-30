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
            case 'add': return round(an * bd + bn * ad, ad * bd, an === 0n && bn === 0n && as && bs);
            case 'subtract': return round(an * bd - bn * ad, ad * bd, an === 0n && bn === 0n && as && !bs);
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
        // A lossy native integer can lie on either side of the nearest
        // binary64 operand, especially when its rounding crosses a binade.
        // Generate exact cancellation, division, and remainder witnesses
        // around every boundary at which the float spacing doubles.
        const seen = new Set(rows.map(row => JSON.stringify(row.slice(0, 5))));
        function appendNew(method, a, b) {
            const key = JSON.stringify([method, ...a, ...b]);
            if (seen.has(key)) return;
            seen.add(key);
            append(method, a, b);
        }
        const view = new DataView(new ArrayBuffer(8));
        function encodeFloat(value) {
            view.setFloat64(0, value, false);
            return view.getBigUint64(0, false);
        }
        function addBoth(method, integer, bits) {
            if (integer < min || integer > max) return;
            const a = ['int', String(integer)], b = ['float', hex(bits)];
            appendNew(method, a, b);
            appendNew(method, b, a);
        }
        for (const exponent of (width === 64 ? [31, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 62, 63] : [15, 30, 31])) {
            const center = 1n << BigInt(exponent);
            const grid = 1n << BigInt(Math.max(0, exponent - 52));
            // Float selection is not the expected arithmetic: round()
            // above evaluates the represented operands exactly.
            for (const offset of new Set([-grid-1n,-grid,-1n,0n,1n,grid,grid+1n])) {
                const magnitude = center + offset;
                for (const sign of [-1n, 1n]) {
                    const integer = sign * magnitude;
                    if (integer < min || integer > max) continue;
                    const nearest = encodeFloat(Number(integer));
                    for (const neighboring of [-1n, 0n, 1n]) {
                        addBoth('subtract', integer, nearest + neighboring);
                    }
                    addBoth('add', integer, nearest ^ (1n << 63n));
                    addBoth('divide', integer, nearest);
                    // Powers of two make the remainder particularly
                    // sensitive to discarded low integer bits.
                    const divisor = encodeFloat(Number(grid));
                    addBoth('remainder', integer, divisor);
                    addBoth('remainder', integer, divisor | (1n << 63n));
                }
            }
        }
        // Mixed positive/negative zeros and exact negative remainders.
        // A zero divisor is exceptional, but the sign of a valid zero
        // result is part of the binary64 arithmetic contract.
        for (const n of [0n, 1n, -1n, min, max, max-1n, min+1n]) {
            for (const bits of [0n, 1n << 63n]) {
                for (const method of ['add', 'subtract', 'multiply', 'divide', 'remainder']) {
                    addBoth(method, n, bits);
                }
            }
        }
        for (const n of [min, max, min+1n, max-1n]) {
            appendNew('divide', ['int','0'], ['int',String(n)]);
        }
        out[width] = rows;
    }
    return {generator:'Independent BigInt rational binary64 oracle; seed 0x56bc1049', widths:out};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/mixed-arithmetic-oracle.json', import.meta.url)), JSON.stringify(generateMixedOracle()) + '\n');
