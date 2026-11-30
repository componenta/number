#!/usr/bin/env node
// Independent BigInt rational binary64 oracle. Native floats select input bits only.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function doubleRoundingCases() {
    // Select represented operands whose exact subnormal result differs
    // from first rounding with an unbounded exponent to p significant bits.
    const hex = n => n.toString(16).padStart(16, '0');
    const view = new DataView(new ArrayBuffer(8));
    function encode(x) { view.setFloat64(0, x, false); return view.getBigUint64(0, false); }
    function rational(bits) {
        const exponent = Number((bits >> 52n) & 2047n);
        const coefficient = (bits & ((1n << 52n) - 1n)) | (exponent ? 1n << 52n : 0n);
        const scale = exponent ? exponent - 1075 : -1074;
        return scale >= 0 ? [coefficient << BigInt(scale), 1n] : [coefficient, 1n << BigInt(-scale)];
    }
    function nearest(n, d, scale) {
        if (scale >= 0) d <<= BigInt(scale); else n <<= BigInt(-scale);
        let q = n / d;
        const remainder = n % d;
        if (2n * remainder > d || (2n * remainder === d && (q & 1n) !== 0n)) ++q;
        return q;
    }
    function viaPrecision(n, d, precision) {
        let exponent = n.toString(2).length - d.toString(2).length;
        if (exponent >= 0 ? n < (d << BigInt(exponent)) : (n << BigInt(-exponent)) < d) --exponent;
        const scale = exponent - precision + 1;
        const coefficient = nearest(n, d, scale);
        return scale >= 0
            ? nearest(coefficient << BigInt(scale), 1n, -1074)
            : nearest(coefficient, 1n << BigInt(-scale), -1074);
    }
    const result = [], seen = new Set();
    let state = 0x4aa912bd;
    const next = () => {
        state ^= state << 13;
        state ^= state >>> 17;
        state ^= state << 5;
        return state >>> 0;
    };
    for (const op of ['multiply', 'divide']) {
        for (const precision of [53, 64]) {
            let count = 0;
            // Keep diverse points on the subnormal grid: zero, tiny
            // subnormals, middle and the normal/subnormal transition.
            for (const k of [0, 1, 2, 1023, 2 ** 20 - 1, 2 ** 40 + 1, 2 ** 51 - 1, 2 ** 52 - 1]) {
                let found = 0;
                for (let i = 0; i < 2048 && found < 2; ++i) {
                    const mantissa = i === 0 ? 1 + 2 ** -52 : 1 + next() * 2 ** -32;
                    const a = encode(mantissa * 2 ** -1022);
                    // The native computation chooses inputs only, not the expected result.
                    const target = (k + 0.5) * 2 ** -52;
                    const center = encode(op === 'multiply' ? target / mantissa : mantissa / target);
                    for (const offset of [-1n, 0n, 1n]) {
                        const b = center + offset;
                        const [an, ad] = rational(a), [bn, bd] = rational(b);
                        const n = op === 'multiply' ? an * bn : an * bd;
                        const d = op === 'multiply' ? ad * bd : ad * bn;
                        const exact = nearest(n, d, -1074);
                        const indirect = viaPrecision(n, d, precision);
                        if (exact === indirect || exact > (1n << 52n)) continue;
                        const key = `${op}/${a}/${b}`;
                        if (seen.has(key)) continue;
                        seen.add(key);
                        result.push([op, hex(a), hex(b), hex(exact)]);
                        result.push([op, hex(a | (1n << 63n)), hex(b), hex(exact | (1n << 63n))]);
                        ++count;
                        ++found;
                        break;
                    }
                }
            }
            if (!count) throw Error(`Missing double-rounding witness: ${op}/${precision}`);
        }
    }
    return result;
}

// Round sqrt by comparing the exact integer radicand with the
// squared midpoint of two neighboring integer output coefficients.
function squareRootCases() {
    const grid = 1n << 52n;
    const hex = n => n.toString(16).padStart(16, '0');
    function nearestRoot(n) {
        let lo = 0n, hi = 1n << BigInt(Math.ceil(n.toString(2).length / 2) + 1);
        while (hi - lo > 1n) {
            const mid = (lo + hi) / 2n;
            if (mid * mid <= n) lo = mid; else hi = mid;
        }
        const midpointSquare = (2n * lo + 1n) ** 2n;
        return lo + (4n * n > midpointSquare || (4n * n === midpointSquare && (lo & 1n)) ? 1n : 0n);
    }
    function expected(bits) {
        const exponent = Number((bits >> 52n) & 2047n);
        const m = (bits & (grid - 1n)) | (exponent ? grid : 0n);
        if (!m) return hex(bits); // Both signs of zero.
        const scale = exponent ? exponent - 1075 : -1074;
        const top = m.toString(2).length - 1 + scale;
        let e = Math.floor(top / 2);
        let q = nearestRoot(m << BigInt(scale - 2 * (e - 52)));
        if (q === 2n * grid) { q >>= 1n; ++e; }
        return hex((BigInt(e + 1023) << 52n) | (q - grid));
    }
    // Deterministic witnesses originally selected using an independent
    // integer square-root search in Python. Verify that every one
    // really distinguishes one rounding from a 64-bit-significand
    // intermediate followed by nearest-even binary64 rounding.
    const witnesses = [
        [7019034744952722n, 1], [7227574359206732n, 1],
        [8587988771550181n, 1], [5319167274881768n, 0],
        [8047326152677852n, 0], [6781593571163707n, 0],
        [5150143116013088n, 1], [7233196185625370n, 1],
        [7246539699694347n, 0], [8151976624154981n, 1],
        [8511884306088379n, 1], [6455095028086354n, 1],
        [4963336232766589n, 1], [8551659877709219n, 1],
        [4701551300840466n, 1], [6841546747312760n, 1],
    ];
    const result = [];
    for (const [m, odd] of witnesses) {
        const radicand = m << BigInt(52 + odd);
        const direct = nearestRoot(radicand);
        const intermediate = nearestRoot(radicand << 22n);
        const q = intermediate >> 11n, remainder = intermediate & 2047n;
        const indirect = q + (remainder > 1024n || (remainder === 1024n && (q & 1n)) ? 1n : 0n);
        if (direct === indirect) throw Error('Not a double-rounding root witness');
        for (const exponent of [-510, -100, -1, 0, 1, 100, 510]) {
            const bits = (BigInt(1023 + 2 * exponent + odd) << 52n) | (m - grid);
            result.push([hex(bits), expected(bits)]);
        }
    }
    for (const bits of [0n, 1n, 2n, 3n, grid - 1n, grid, grid + 1n,
            0x7fefffffffffffffn, 0x8000000000000000n]) {
        result.push([hex(bits), expected(bits)]);
    }
    return result;
}

function binary64Oracle() {
    const hex=x=>x.toString(16).padStart(16,'0');
    const encode=value=>{const view=new DataView(new ArrayBuffer(8));view.setFloat64(0,value,false);return hex(view.getBigUint64(0,false))};
    const decode=bits=>{
        const v=BigInt('0x'+bits),negative=(v>>63n)!==0n,biased=Number((v>>52n)&2047n);
        let m=(v&((1n<<52n)-1n))|(biased?1n<<52n:0n);
        if(negative)m=-m;
        const exponent=biased?biased-1075:-1074;
        return exponent>=0?[m<<BigInt(exponent),1n,negative]:[m,1n<<BigInt(-exponent),negative];
    };
    const magnitude=n=>n<0n?-n:n;
    const bitsLength=n=>n.toString(2).length;
    const round=(n,d,negativeZero=false)=>{
        if(d<0n){d=-d;n=-n;}
        const sign=n<0n||(n===0n&&negativeZero)?1n<<63n:0n;
        n=magnitude(n);
        if(n===0n)return hex(sign);
        let e=bitsLength(n)-bitsLength(d);
        if(e>=0?n<(d<<BigInt(e)):(n<<BigInt(-e))<d)--e;
        if(e>1023)return 'overflow';
        if(e<-1075)return hex(sign);
        let scale=Math.max(-1074,e-52);
        if(scale>=0)d<<=BigInt(scale);else n<<=BigInt(-scale);
        let q=n/d;
        const rem=n%d;
        if(rem*2n>d||(rem*2n===d&&(q&1n)!==0n))++q;
        if(q===1n<<53n){q>>=1n;++scale;}
        if(q<1n<<52n)return hex(sign|q);
        const biased=scale+1075;
        if(biased>=2047)return 'overflow';
        return hex(sign|(BigInt(biased)<<52n)|(q-(1n<<52n)));
    };
    const expected=(op,a,b)=>{
        const [an,ad,as]=decode(a),[bn,bd,bs]=decode(b);
        switch(op){
            case 'add':return round(an*bd+bn*ad,ad*bd,an===0n&&bn===0n&&as&&bs);
            case 'subtract':return round(an*bd-bn*ad,ad*bd,an===0n&&bn===0n&&as&&!bs);
            case 'multiply':return round(an*bn,ad*bd,as!==bs);
            case 'divide':return bn===0n?'division_by_zero':round(an*bd,ad*bn,as!==bs);
            case 'remainder':{
                if(bn===0n)return 'division_by_zero';
                const q=an*bd/(ad*bn);
                return round(an*bd-q*bn*ad,ad*bd,as);
            }
            default:throw Error(op);
        }
    };
    const pairs=new Map();
    const pair=(a,b)=>pairs.set(a+':'+b,[a,b]);
    const nativePair=(a,b)=>pair(encode(a),encode(b));
    const zeros=[0,-0],unit=Number.MIN_VALUE,maximum=Number.MAX_VALUE,minimum=2**-1022;
    for(const a of zeros)for(const b of zeros)nativePair(a,b);
    for(const a of [unit,-unit,minimum,-minimum,maximum,-maximum,1,-1,3,-3]){
        for(const z of zeros){nativePair(a,z);nativePair(z,a);}
    }
    for(const [a,b] of [
        [1,2**-53+2**-65],[1,2**-53],[1,2**-53-2**-65],
        [1,-(2**-54+2**-66)],[1,-(2**-54)],[1,-(2**-54-2**-66)],
        [maximum,2**970],[maximum,2**970-2**917],
        [maximum,-maximum],[minimum,1-2**-53],[minimum,1-2**-52],
        [unit,0.5],[unit,0.5000000000000001],[3*unit,0.5],[5*unit,0.5],
        [1,3],[3,7],[7,3],[2**53,3],[maximum,unit],[unit,maximum],
        [1+2**-52,1-2**-53],[2**-511,2**-512],[2**-537,2**-538],
        [minimum-unit,unit],[minimum,minimum-unit],
    ]){
        for(const sign of [1,-1]){nativePair(sign*a,b);nativePair(b,sign*a);}
    }
    let state=0x239a3aaf;
    const next=()=>{state^=state<<13;state^=state>>>17;state^=state<<5;return state>>>0;};
    const randomBits=()=>{
        let value=(BigInt(next())<<32n)|BigInt(next());
        if(((value>>52n)&2047n)===2047n)value^=1n<<52n;
        return hex(value);
    };
    for(let i=0;i<32;i++)pair(randomBits(),randomBits());
    const originalPairs = [...pairs.values()];
    // In the normal range a hypothetical 64-bit-significand intermediate
    // can round to a binary64 midpoint even when the exact result lies
    // strictly on one side. Select witnesses using integer ratios only.
    // The input coefficients represent numbers in [1, 2); multiplying
    // the left operand by a power of two translates the same witness
    // to other normal binades without changing significand rounding.
    function normalDoubleRoundingPairs() {
        const grid = 1n << 52n;
        function order(n, d) {
            let e = n.toString(2).length - d.toString(2).length;
            if (e >= 0 ? n < (d << BigInt(e)) : (n << BigInt(-e)) < d) --e;
            return e;
        }
        function nearest(n, d) {
            const q = n / d, twice = 2n * (n % d);
            return q + (twice > d || (twice === d && (q & 1n) !== 0n) ? 1n : 0n);
        }
        let seed = 0x9fe4315b;
        const next = () => {
            seed ^= seed << 13;
            seed ^= seed >>> 17;
            seed ^= seed << 5;
            return seed >>> 0;
        };
        const coefficient = () => grid | ((BigInt(next()) << 32n | BigInt(next())) & (grid - 1n));
        for (const op of ['multiply', 'divide']) {
            const found = new Set();
            for (let i = 0; i < 250000 && found.size < 12; ++i) {
                const a = coefficient(), b = coefficient();
                const n = op === 'multiply' ? a * b : a;
                const d = op === 'multiply' ? grid * grid : b;
                const shift = 52 - order(n, d);
                const direct = nearest(n << BigInt(shift), d);
                const intermediate = nearest(n << BigInt(shift + 11), d);
                const indirect = nearest(intermediate, 1n << 11n);
                if (direct === indirect) continue;
                // Keep both orientations of the rounding error and a
                // mix of parity and product/quotient binary orders.
                const key = `${direct < indirect}/${order(n, d)}/${a}/${b}`;
                if (found.has(key)) continue;
                found.add(key);
                for (const exponent of [-900, -1, 0, 1, 900]) {
                    const left = hex((BigInt(1023 + exponent) << 52n) | (a - grid));
                    const right = hex((1023n << 52n) | (b - grid));
                    pair(left, right);
                    pair(hex(BigInt('0x' + left) | (1n << 63n)), right);
                }
            }
            if (found.size !== 12) throw Error(`Insufficient normal double-rounding witnesses: ${op}`);
        }
    }
    normalDoubleRoundingPairs();
    const arithmetic=[];
    for(const [a,b] of originalPairs)for(const op of ['add','subtract','multiply','divide','remainder'])arithmetic.push([op,a,b,expected(op,a,b)]);
    arithmetic.push(...doubleRoundingCases());
    const originalKeys = new Set(originalPairs.map(([a,b])=>a+':'+b));
    for (const [a,b] of pairs.values()) {
        if (originalKeys.has(a+':'+b)) continue;
        for (const op of ['multiply','divide']) arithmetic.push([op,a,b,expected(op,a,b)]);
    }
    const parityBits=new Set([
        ...[0,-0,1,-1,2,-2,3,-3,4,-4,6,-6,0.5,-0.5,1.5,-1.5,unit,-unit,minimum,-minimum,maximum,-maximum,
            2**31-1,2**31,2**31+1,2**32-1,2**32,2**32+1,2**52-1,2**52-0.5,2**52,2**52+1,
            2**53-1,2**53,2**53+2,-(2**52+1),-(2**53-1),-(2**53+2),2**63,-(2**63)].map(encode),
    ]);
    for(let i=0;i<24;i++)parityBits.add(randomBits());
    const parity=[...parityBits].map(bits=>{const [n,d]=decode(bits);return [bits,n%d===0n?Number(magnitude(n/d)%2n):null];});
    return {arithmetic,parity,squareRoot:squareRootCases()};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/binary64-basic-oracle.json', import.meta.url)), JSON.stringify(binary64Oracle()) + '\n');
