#!/usr/bin/env node
// Independent BigInt reference, not PHP conversion or arithmetic code.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateNativeOracle() {
    let state=0x719db1a3;
    function next() {
        state ^= state << 13; state ^= state >>> 17; state ^= state << 5;
        return state >>> 0;
    }
    const abs = n => n < 0n ? -n : n;
    function gcd(a,b) {
        a=abs(a); b=abs(b);
        while(b!==0n) {const r=a%b;a=b;b=r;}
        return a;
    }
    const result={};
    for(const bits of [32,64]) {
        const min=-(1n<<BigInt(bits-1)), max=-min-1n;
        const checked=n=>n<min||n>max?null:String(n);
        const random=()=>BigInt.asIntN(bits,(BigInt(next())<<32n)|BigInt(next()));
        const radix=[],arithmetic=[],powers=[];
        for(let r=2;r<=36;r++) {
            const target=2+(r*13)%35;
            for(const n of [min-1n,min,min+1n,-BigInt(r),-1n,0n,1n,BigInt(r)-1n,BigInt(r),max-1n,max,max+1n,random()]) {
                const sign=n<0n?'-':'+';
                const canonical=n.toString(r);
                const input=sign+'000'+abs(n).toString(r).toUpperCase();
                radix.push([r,target,String(n),canonical,input,n.toString(target),checked(n)]);
            }
        }
        const edges=[min,min+1n,-42n,-2n,-1n,0n,1n,2n,42n,max-1n,max];
        function pair(a,b) {
            const d=gcd(a,b);
            const l=d===0n?0n:abs(a*b)/d;
            arithmetic.push([String(a),String(b),checked(d),checked(l)]);
        }
        for(const a of edges) for(const b of edges) pair(a,b);
        for(let i=0;i<70;i++) {
            const a=random(),b=random();
            pair(a,b);
            // Bounded products produce shared factors and representable LCMs.
            const factor=BigInt(1+next()%1000);
            pair(BigInt.asIntN(bits-10,a)*factor,BigInt.asIntN(bits-10,b)*factor);
        }
        for(const a of [min,min+1n,-123n,-3n,-2n,-1n,0n,1n,2n,3n,123n,max]) {
            for(const n of [0,1,2,3,7,15,31,32,62,63,64,127]) {
                powers.push([String(a),n,checked(a**BigInt(n))]);
            }
        }
        let f=1n,p=0n,q=1n;
        const sequences=[];
        for(let n=0;n<=96;n++) {
            if(n>0) f*=BigInt(n);
            sequences.push([n,checked(f),checked(p)]);
            [p,q]=[q,p+q];
        }
        result[bits]={radix,arithmetic,powers,sequences};
    }
    return result;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/native-contract-oracle.json', import.meta.url)), JSON.stringify(generateNativeOracle()) + '\n');
