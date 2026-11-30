#!/usr/bin/env node
// Exact binary64 midpoint decimals, including the zero and infinity boundaries.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateDecimalMidpoints(){
    // Work in units of 2^-1074. Midpoints are integer multiples of
    // 2^-1075, including the hypothetical next value after MAX_VALUE.
    const mask=(1n<<52n)-1n, inf=0x7ff0000000000000n;
    function units(b){
        if(b===inf)return 1n<<2098n;
        const e=(b>>52n)&2047n;
        return ((b&mask)|(e?1n<<52n:0n))<<BigInt(e?e-1n:0n);
    }
    function expected(b){return b===0n||b===inf?'overflow':b.toString(16).padStart(16,'0')}
    const rows=[];
    for(const lower of [0n,1n,2n,3n,0x000ffffffffffffen,0x000fffffffffffffn,
        0x0010000000000000n,0x0010000000000001n,0x3fb9999999999999n,
        0x3fb999999999999an,0x3fdfffffffffffffn,0x3fe0000000000000n,
        0x3fefffffffffffffn,0x3ff0000000000000n,0x3ff0000000000001n,
        0x433fffffffffffffn,0x4340000000000000n,0x7feffffffffffffen,0x7fefffffffffffffn]){
        const upper=lower+1n;
        let coefficient=(units(lower)+units(upper))*5n**1075n;
        let scale=-1075;
        while(coefficient%10n===0n){coefficient/=10n;scale++}
        rows.push({coefficient:String(coefficient),scale,
            expected:[expected(lower),expected((lower&1n)?upper:lower),expected(upper)]});
    }
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/decimal-midpoint-oracle.json', import.meta.url)), JSON.stringify(generateDecimalMidpoints()) + '\n');
