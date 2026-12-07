#!/usr/bin/env node
// Independent exact BigInt expectations for decimal integer arithmetic.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function correctionCases(){
    // Construct a prefix one less than a multiple of a normalized
    // divisor with at least three limbs. Its truncated leading digits
    // can overestimate the true quotient by one. Appending a complete
    // divisor-width suffix makes an exact multiple, so skipping the
    // add-back may turn a mathematically true result into false.
    const rows=[],seen=new Set();
    function add(n,d){
        const key=String(n)+":"+String(d);
        if(seen.has(key))return;
        seen.add(key);
        rows.push([String(n),String(d),n%d===0n]);
    }
    for(const base of [10000n,1000000000n]){
        for(const length of [3,4,6,9]){
            const scale=base**BigInt(length-1),suffix=base**BigInt(length);
            const divisors=[base/2n*scale+1n,(base/2n+1n)*scale+(base-1n)*base+1n,(base-1n)*scale+scale-1n];
            for(const d of divisors)for(const q of [1n,base/2n-1n,base-2n]){
                const prefix=(q+1n)*d-1n;
                const extended=prefix*suffix;
                const exact=extended+(d-extended%d)%d;
                for(const n of [prefix,exact-1n,exact,exact+1n])add(n,d);
            }
        }
    }
    // Maximum default public operand length; sparse coefficients and
    // long carry/borrow chains are independently evaluated by BigInt.
    for(const [d,q] of [
        [10n**2048n-17n,10n**2048n-1n],
        [10n**2047n+10n**1024n+97n,10n**2048n-1n],
        [10n**2048n-1n,10n**2047n+10n**1024n+1n],
    ]){
        const n=d*q;
        add(n-1n,d);add(n,d);add(n+1n,d);
    }
    // An add-back carry must propagate when a limb sum equals the
    // limb base, not only when it is larger. For d = B^2+B+1,
    // B^3 is congruent to one modulo d. Therefore each constructed
    // extended prefix is an exact multiple with a nontrivial remainder
    // in the preceding division step. Also test its adjacent integers.
    for(const base of [10000n,1000000000n]){
        const d=base*base+base+1n;
        for(const q of [2n,3n,base/2n,base-1n]){
            for(const blocks of [1n,2n,3n]){
                const n=(q*d-1n)*base**(3n*blocks)+1n;
                if(n%d!==0n)throw Error('invalid exact add-back fixture');
                add(n-1n,d);add(n,d);add(n+1n,d);
            }
        }
        // This product requires two successive add-backs during division.
        // The exact multiple and its neighbors share the same leading limbs.
        const divisor = (base / 2n) * base ** 2n + base - 1n;
        const quotient = (base / 2n + 3n) * base ** 2n - base - 1n;
        const multiple = divisor * quotient;
        for (const n of [multiple - 1n, multiple, multiple + 1n]) add(n, divisor);
    }
    return rows;
}

function decimalIntegerOracle(){
    const out={arithmetic:[],factors:[],division:[],products:[]};
    let state=0x79d2bc11;
    const next=()=>{state^=state<<13;state^=state>>>17;state^=state<<5;return state>>>0;};
    const nines=n=>10n**BigInt(n)-1n;
    const sample=n=>{let s=String(1+next()%9);for(let i=1;i<n;i++)s+=String(next()%10);return BigInt(s)};
    const abs=n=>n<0n?-n:n;
    const append=(a,b)=>out.arithmetic.push([String(a),String(b),String(a+b),a<b?-1:a>b?1:0,String(abs(a-b))]);
    for(const n of [1,2,3,4,8,9,10,17,18,19,20,32,36,54,100,256]){
        const base=10n**BigInt(n);
        for(const [a,b] of [[base-1n,1n],[base,1n],[base+1n,base],[base-1n,base-1n],[base,0n]])append(a,b);
        append(sample(n),sample(1+next()%n));
    }
    append(0n,0n);
    const div=(a,b)=>out.division.push([String(a),String(b),a%b===0n]);
    for(const base of [10000n,1000000000n]){
        const ds=[base-1n,base+1n,base*base-1n,base*base+base-1n,
            (base/2n)*base+base-1n,(base/2n)*base*base+base*base-1n,
            base*base+1n,base*base+base,base**3n-1n,
            (base-1n)*base**2n+base-1n,base**3n+base**2n+base-1n];
        const qs=[1n,2n,base-2n,base-1n,base,base+1n,base**2n-1n,base**2n+1n];
        for(const b of ds)for(const q of qs){
            div(b*q,b);div(b*q-1n,b);div(b*q+1n,b);
        }
    }
    for(let i=0;i<32;i++){
        const b=sample(1+next()%120),q=sample(1+next()%120);
        div(b*q,b);div(b*q+(b>1n?b-1n:1n),b);
    }
    div(0n,1n);div(0n,7n);div(0n,10n**100n+3n);div(1n,1n);div(1n,2n);
    // Factor valuation is computed from known integer construction, not
    // by reproducing the production block-division algorithm.
    for(const factor of [2,5]){
        const f=BigInt(factor),other=BigInt(factor===2?5:2);
        for(const n of [0,1,2,6,7,8,13,14,15,16,17,18,19,29,30,31,32,33,63,64,65,127,128,255,1024]){
            const coprime=17n*other**BigInt(n%11)*((10n**BigInt(n%14))+1n);
            const value=coprime*f**BigInt(n);
            // 10^0+1 is even, so choose a guaranteed coprime multiplier.
            const v=n%14===0&&factor===2?17n*other**BigInt(n%11)*3n*f**BigInt(n):value;
            const c=v/f**BigInt(n);
            if(c%f===0n)throw Error("invalid factor fixture");
            for(const limit of new Set([null,0,1,Math.max(0,n-1),n,n+1])){
                const extracted=limit===null?n:Math.min(n,limit);
                out.factors.push([String(v),factor,limit,extracted,String(c*f**BigInt(n-extracted))]);
            }
        }
        out.factors.push(["0",factor,null,0,"0"]);
    }
    function products(arithmetic){
        const rows=arithmetic.map(([a,b])=>[a,b,String(BigInt(a)*BigInt(b))]);
        for(const n of [4,9,18,36,63,100,512]){
            const a=10n**BigInt(n)-1n,b=10n**BigInt(n*2+1)+1n;
            for(const [x,y] of [[a,a],[a,b],[b,b],[a,0n],[a,1n],[a,10n**BigInt(n)]]){
                rows.push([String(x),String(y),String(x*y)]);
            }
        }
        return rows;
    }
    out.products=products(out.arithmetic);
    out.correction=correctionCases();
    return out;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/unsigned-decimal-oracle.json', import.meta.url)), JSON.stringify(decimalIntegerOracle()) + '\n');
