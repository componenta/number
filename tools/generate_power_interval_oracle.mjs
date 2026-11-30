#!/usr/bin/env node
// Independent exact power/root enclosure oracle using BigInt.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generatePowerIntervalOracle() {
    // Independent reference: compute exact base^n, then use integer
    // binary search to bracket its 2^rootSteps-th root on a p-bit grid.
    // Do not repeat the production repeated-squaring interval algorithm.
    function canonical(n,e) {
        if(n<=0n)throw Error("positive coefficient required");
        const bits=n.toString(2);
        const trimmed=bits.replace(/0+$/,"");
        return [1,trimmed,e+bits.length-trimmed.length];
    }
    function coefficient(a){return BigInt("0b"+a[1]);}
    function mul(a,b){return canonical(coefficient(a)*coefficient(b),a[2]+b[2]);}
    function integerRoot(n,degree) {
        let lo=0n,hi=1n<<BigInt(Math.ceil(n.toString(2).length/degree)+1);
        const d=BigInt(degree);
        while(lo+1n<hi){const mid=(lo+hi)/2n;if(mid**d<=n)lo=mid;else hi=mid;}
        return lo;
    }
    function tight(base,n,rootSteps,p){
        const degree=2**rootSteps;
        let numerator=coefficient(base)**BigInt(n);
        const exponent=base[2]*n;
        const order=Math.floor((numerator.toString(2).length-1+exponent)/degree);
        const scale=order-p+1,shift=exponent-degree*scale;
        let denominator=1n;
        if(shift>=0)numerator<<=BigInt(shift);else denominator<<=BigInt(-shift);
        const q=integerRoot(numerator/denominator,degree);
        const exact=q**BigInt(degree)*denominator===numerator;
        return [canonical(q,scale),canonical(q+(exact?0n:1n),scale)];
    }
    const normal=[],extreme=[];
    function append(base,n,roots,p,exact=false) {
        const [lo,hi]=tight(base,n,roots,p);
        // A directed rounding of a positive value has relative error at
        // most eps=2^(1-p). The successive square-root factors contribute
        // at most two such errors per leaf, and multiplication at most
        // n more. Thus 3n+1 is conservative. Bernoulli's inequality
        // bounds downward propagation by 1-m*eps; upward propagation
        // by 1/(1-m*eps) <= 1+2*m*eps when m*eps <= 1/2.
        const grid=1n<<BigInt(p-1),m=BigInt(3*n+1);
        if(2n*m>grid)throw Error("fixture error budget too wide");
        const lowerMin=mul(lo,canonical(grid-m,1-p));
        const upperMax=mul(hi,canonical(grid+2n*m,1-p));
        if(exact&&JSON.stringify(lo)!==JSON.stringify(hi))throw Error("not exact");
        normal.push({base,exponent:n.toString(2),roots,precision:p,limit:2048,
            lowerMin,lowerMax:lo,upperMin:hi,upperMax,exact});
    }
    let seed=0xb5ad4cef;
    const next=()=>{seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0};
    for(const p of [8,16,32,53,128,256]){
        for(const roots of [0,1,2,4]){
            const degree=2**roots;
            for(const n of [0,1,3,7,15]){
                append(canonical(1n,degree),n,roots,p,true);
                append(canonical(1n,-degree),n,roots,p,true);
            }
            for(const n of [1,3,6,13]){
                for(const base of [canonical(3n,-2),canonical(5n,-2),canonical(7n,1)]){
                    append(base,n,roots,p);
                }
            }
        }
        for(let i=0;i<8;i++){
            const length=1+next()%Math.min(p,20);
            const v=(1n<<BigInt(length-1))|((BigInt(next())<<32n|BigInt(next()))&((1n<<BigInt(length-1))-1n));
            append(canonical(v,next()%41-20),1+next()%15,next()%5,p);
        }
    }
    // Independent exact identities for huge bit-string exponents.
    // For the near-one bases Bernoulli gives a sufficient growth bound:
    // (1+2^-52)^(2^1023) >= 1+2^971; applying the inequality to
    // blocks of 2^63 gives (1+2^-52)^(2^63) >= 2049,
    // and an additional 2^960 such blocks proves the cutoff. Similarly
    // 1/(1-2^-53)>1+2^-53 proves decay. No huge power is materialized.
    for(const roots of [0,1,4]){
        const exponent="1"+"0".repeat(1023),degree=2**roots;
        for(const e of [degree,-degree])extreme.push({base:canonical(1n,e),exponent,roots,precision:128,limit:2048,expected:e>0?1:-1});
    }
    extreme.push({base:canonical((1n<<52n)+1n,-52),exponent:"1"+"0".repeat(1023),roots:0,precision:128,limit:2048,expected:1});
    extreme.push({base:canonical((1n<<53n)-1n,-53),exponent:"1"+"0".repeat(1023),roots:0,precision:128,limit:2048,expected:-1});
    return {normal,extreme};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/power-interval-oracle.json', import.meta.url)), JSON.stringify(generatePowerIntervalOracle()) + '\n');
