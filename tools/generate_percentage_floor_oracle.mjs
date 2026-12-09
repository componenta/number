#!/usr/bin/env node
// Independent exact decimal percentage floor oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generatePercentageFloorOracle() {
    // Decimal semantics: the percentage is the shortest round-trip decimal,
    // not the exact dyadic value stored in the binary64 operand.
    const bits = n => {
        const view = new DataView(new ArrayBuffer(8));
        view.setFloat64(0, n, false);
        return view.getBigUint64(0, false).toString(16).padStart(16, '0');
    };
    const fromBits = n => {
        const view = new DataView(new ArrayBuffer(8));
        view.setBigUint64(0, n, false);
        return view.getFloat64(0, false);
    };
    function floorPercentage(count, percentage) {
        const [mantissa, exponent = '0'] = percentage.toString().split('e');
        const [whole, fraction = ''] = mantissa.split('.');
        const coefficient = BigInt(whole + fraction);
        const scale = Number(exponent) - fraction.length - 2;
        return scale >= 0
            ? count * coefficient * 10n ** BigInt(scale)
            : count * coefficient / 10n ** BigInt(-scale);
    }
    const result = {};
    for (const width of [32, 64]) {
        const maximum = (1n << BigInt(width - 1)) - 1n;
        const groups = {decimal: [], boundary: [], limits: [], scientific: [], nativeProducts: []};
        const seen = new Set();
        function append(group, count, percentage) {
            if (count < 0n || count > maximum || !Number.isFinite(percentage)
                || percentage < 0 || percentage > 100) return;
            const key = `${count}/${bits(percentage)}`;
            if (seen.has(key)) return;
            seen.add(key);
            groups[group].push([String(count), bits(percentage), String(floorPercentage(count, percentage))]);
        }
        function neighbors(group, count, percentage) {
            append(group, count, percentage);
            const center = BigInt('0x' + bits(percentage));
            for (const offset of [-2n, -1n, 1n, 2n]) {
                if (center + offset >= 0n && center + offset < (1n << 63n)) {
                    append(group, count, fromBits(center + offset));
                }
            }
        }
        // Exact decimal grid and both native zero signs.
        const ordinaryCounts = [0n, 1n, 3n, 99n, 100n, 101n, 1000n, 10001n];
        const percentages = [0, -0, 0.1, 0.3, 0.125, 0.0001, 0.1234, 0.12345,
            1.23456789012345, 33.33333333333333, 50, 99.99999999999999, 100];
        for (const count of ordinaryCounts) {
            for (const percentage of percentages) append('decimal', count, percentage);
        }

        // Test a small window around percentages that make the exact
        // decimal result cross an integer bucket. Native division here
        // merely chooses inputs; the oracle never uses it for the result.
        const boundaryCounts = [3n, 7n, 11n, 99n, 100n, 101n, 999n, 1000n, 1001n,
            999999937n, maximum / 2n, maximum - 1n, maximum];
        if (width === 64) boundaryCounts.push(2n ** 53n - 1n, 2n ** 53n, 2n ** 53n + 1n);
        for (const count of boundaryCounts) {
            for (const target of new Set([1n, count / 2n, count - 1n, count])) {
                neighbors('boundary', count, Number(100n * target) / Number(count));
            }
        }

        // Products spanning native multiplication limits and subnormal
        // percentages. Exact expectations remain small enough for int.
        for (const count of [maximum - 2n, maximum - 1n, maximum]) {
            for (const percentage of [Number.MIN_VALUE, 1e-100, 1e-20, 1e-18, 1e-17,
                1e-10, 0.0001, 0.1234, 0.12345, 0.1, 0.3, 1.23456789012345,
                29.5, 50.00000000000001, 99.99999999999999, 100]) {
                append('limits', count, percentage);
            }
        }
        let state = 0x918374ab;
        const next = () => {
            state ^= state << 13;
            state ^= state >>> 17;
            state ^= state << 5;
            return state >>> 0;
        };
        for (let i = 0; i < 32; ++i) {
            const count = ((BigInt(next()) << 32n) | BigInt(next())) % maximum + 1n;
            const target = BigInt(next()) * count / 0x100000000n;
            neighbors('boundary', count, Number(100n * target) / Number(count));
        }
        // Exact powers of ten below the short-decimal fast path, with
        // scientific notation trailing zeros and neighboring binary64 values.
        for (const exponent of [5, 6, 7, 8, 10, 12, 14, 16, 17]) {
            const percentage = Number('1e-' + exponent);
            const unitCount = 10n ** BigInt(exponent + 2);
            for (const multiple of [1n, 2n, 10n]) {
                const boundary = multiple * unitCount;
                for (const offset of [-1n, 0n, 1n]) {
                    neighbors('scientific', boundary + offset, percentage);
                }
            }
        }

        // Neighboring counts around exact integer quotients and native-size
        // coefficient products. Exercise equivalent decimal forms without
        // relying on the production fast-path choice.
        for (const percentage of [0.0001,0.0002,0.005,0.125,0.1234,12.3456,12.34567,99.9999,50.00000000000001,1e-9,1e-10,1e-15,0.9999999999999999,9.999999999999998]) {
            const [mantissa, exponent = '0'] = percentage.toString().split('e');
            const [whole, fraction = ''] = mantissa.split('.');
            let numerator = BigInt(whole + fraction);
            let denominator = 10n ** BigInt(fraction.length + 2 - Number(exponent));
            while (numerator % 10n === 0n && denominator > 1n) {
                numerator /= 10n;
                denominator /= 10n;
            }
            const nativeLimit = maximum / numerator;
            const lastExact = maximum / denominator * denominator;
            const anchors = [nativeLimit, denominator, lastExact, maximum];
            for (const anchor of anchors) {
                for (const delta of [-1n, 0n, 1n]) {
                    append('nativeProducts', anchor + delta, percentage);
                }
            }
        }

        result[width] = groups;
    }
    return result;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/percentage-floor-oracle.json', import.meta.url)), JSON.stringify(generatePercentageFloorOracle()) + '\n');
