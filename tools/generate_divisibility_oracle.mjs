#!/usr/bin/env node
// Independent BigInt rational divisibility oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateDivisibilityOracle() {
    const rows=[];
    const append=(a,ae,b,be,label)=>{
        const shift=ae-be;
        const numerator=shift>=0?a*10n**BigInt(shift):a;
        const denominator=shift>=0?b:b*10n**BigInt(-shift);
        rows.push([`${a}e${ae}`,`${b}e${be}`,numerator%denominator===0n,label]);
    };
    // Target factor-block boundaries for both 32-bit and 64-bit implementations.
    for (const f of [2n,5n]) {
        for (const n of [1,7,8,13,14,15,16,17,18,32,33,34,63,64,65,255,1024]) {
            const b=17n*f**BigInt(n);
            const s=Math.max(0,n-2);
            append(17n*f**BigInt(n-s),s,b,0,`factor-${f}-${n}-exact`);
            append(17n*f**BigInt(Math.max(0,n-s-1)),s,b,0,`factor-${f}-${n}-missing`);
            append(17n,n,b,0,`factor-${f}-${n}-scale-sufficient`);
            append(19n,n,b,0,`factor-${f}-${n}-coprime-mismatch`);
            append(b*3n,0,-b,0,`factor-${f}-${n}-equal-scale`);
        }
    }
    const ds=[9999n,10001n,999999999n,1000000001n,999999999999999999n,1000000000000000001n,999999999000000001n,1000000010000000001n];
    const qs=[10001n,1000000001n,999999999999999999n,1000000000000000001n];
    for(const b of ds) for(const q of qs) {
        append(b*q,0,b,0,'limb-boundary-exact');
        append(b*q-1n,0,b,0,'limb-boundary-below');
        append(-b*q-1n,0,-b,0,'limb-boundary-above');
    }
    for(const b of [3n,7n,17n,128n,625n,2n**80n*17n,5n**80n*17n]){
        append(b*13n,999,b,999,'large-common-positive-scale');
        append(b*13n,-999,b,-999,'large-common-negative-scale');
        append(b*100n,-3,b,-1,'trailing-zero-normalization');
        append(b*100n+1n,-3,b,-1,'nonintegral-after-scale');
        append(b-1n,0,b,0,'magnitude-smaller');
        append(-b,0,b,0,'equal-absolute-value');
    }
    // Arbitrarily long exponent text: use exact integer relationships whose
    // truth is independent of the exponent's magnitude, without materializing powers.
    const e='9'.repeat(120);
    for(const prefix of ['', '-']) {
        rows.push([`21e${prefix}${e}`,`7e${prefix}${e}`,true,'arbitrary-equal-scale']);
        rows.push([`22e${prefix}${e}`,`7e${prefix}${e}`,false,'arbitrary-equal-scale']);
    }
    rows.push([`1e-${e}`, '1', false, 'arbitrary-smaller']);
    rows.push([`2e${e}`, '128', true, 'arbitrary-positive-shift']);
    rows.push([`2e${e}`, '7', false, 'arbitrary-coprime-mismatch']);
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/divisibility-limbs-oracle.json', import.meta.url)), JSON.stringify(generateDivisibilityOracle()) + '\n');
