#!/usr/bin/env node
// Independent decimal and exact rational quotient-tolerance expectations.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateDivisibilityToleranceOracle(){
    const out=[],seen=new Set();
    const abs=n=>n<0n?-n:n;
    const gcd=(a,b)=>{while(b){[a,b]=[b,a%b]}return a;};
    const rational=(n,d)=>{if(d<0n){n=-n;d=-d}const g=gcd(abs(n),d);return [n/g,d/g]};
    const div=(a,b)=>rational(a[0]*b[1],a[1]*b[0]);
    const cmp=(a,b)=>{const delta=a[0]*b[1]-b[0]*a[1];return delta<0n?-1:delta>0n?1:0};
    const mul=(a,b)=>rational(a[0]*b[0],a[1]*b[1]);
    const difference=(a,b)=>rational(abs(a[0]*b[1]-b[0]*a[1]),a[1]*b[1]);
    const toBits=x=>{const view=new DataView(new ArrayBuffer(8));view.setFloat64(0,x,false);return view.getBigUint64(0,false)};
    const fromBits=x=>{const view=new DataView(new ArrayBuffer(8));view.setBigUint64(0,x,false);return view.getFloat64(0,false)};
    const hex=x=>x.toString(16).padStart(16,'0');
    const binary=x=>{
        const bits=toBits(x),e=Number((bits>>52n)&2047n),s=bits>>63n?-1n:1n;
        const n=s*((bits&((1n<<52n)-1n))|(e?1n<<52n:0n)),scale=e?e-1075:-1074;
        return scale>=0?rational(n<<BigInt(scale),1n):rational(n,1n<<BigInt(-scale));
    };
    const decimal=s=>{
        const m=/^(-?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/.exec(s);
        if(!m)throw Error("unexpected decimal: "+s);
        const fraction=m[3]??'',n=BigInt(m[2]+fraction)*(m[1]?-1n:1n),scale=Number(m[4]??0)-fraction.length;
        return scale>=0?rational(n*10n**BigInt(scale),1n):rational(n,10n**BigInt(-scale));
    };
    const cap=binary(1e-9),eps=[1n,1n<<49n],maximum=[1n<<53n,1n];
    function append(kind,input,value,label){
        if(!Number.isFinite(value))return;
        const bits=hex(toBits(value)),key=kind+":"+input+":"+bits;
        if(seen.has(key))return;seen.add(key);
        const represented=kind==='float'?fromBits(BigInt('0x'+input)):Number(input);
        const configured=decimal(kind==='float'?String(represented):input);
        const strict=div(decimal(String(value)),configured)[1]===1n;
        let approximate=strict;
        if(!strict&&Number.isFinite(represented)&&represented!==0&&cmp(decimal(String(represented)),configured)===0){
            let q=div(binary(value),binary(represented));q=[abs(q[0]),q[1]];
            // Exact rational nearest integer, independently of native division.
            let nearest=q[0]/q[1];const tail=q[0]%q[1];
            if(tail*2n>q[1]||(tail*2n===q[1]&&(nearest&1n)))nearest++;
            const relative=mul(eps,cmp(q,[1n,1n])<0?[1n,1n]:q);
            approximate=nearest>=1n&&cmp(q,maximum)<=0&&cmp(difference(q,[nearest,1n]),cap)<=0&&cmp(difference(q,[nearest,1n]),relative)<=0;
        }
        out.push([kind,input,bits,strict,approximate,label]);
    }
    function around(divisor,k,offsets,label){
        const center=divisor*k;
        if(!Number.isFinite(center)||center<=0)return;
        const b=toBits(center),d=hex(toBits(divisor));
        for(const offset of offsets){
            const target=b+BigInt(offset);
            if(target<0n||target>=0x7ff0000000000000n)continue;
            append('float',d,fromBits(target),label);
        }
    }
    // Relative tolerance: straddle the exact 7, 8 and 9 epsilon policies.
    for(const d of [1,0.1,3,7,0.125])for(const k of [1,3]){
        around(d,k,[-18,-17,-16,-15,-9,-8,-7,-1,0,1,7,8,9,10],"relative boundary");
    }
    // Absolute cap dominates here. The exact rational error may differ
    // from the rounded native quotient's apparent fractional part.
    for(const d of [1,0.1,3,7])for(const k of [2**19,2**20,2**23]){
        around(d,k,[-10,-9,-5,-4,-3,-1,0,1,3,4,5,9,10],"absolute boundary");
    }
    for(const d of [3,7,0.125,1.25,1.0000000000000002])for(const k of [2**53-2,2**53,2**53+2]){
        around(d,k,[-1,0,1],"maximum quotient boundary");
    }
    // Strict decimal matches have priority even beyond the binary quotient cap.
    for(const [d,value] of [['1',2**54],['0.1',1e100],['3e-10000',1],['3e10000',1],
        ['0.10000000000000001',0.3],['9007199254740993',2**53],
        ['3.00000000000000000001',3],['1e-10000',1],['1e10000',0],
        ['-1',0],['-3',1.5],['-1',-(1+8*2**-52)],['0.1',-(0.1+0.2)]]){
        append('decimal',d,value,"decimal conversion and exact priority");
    }
    for(const d of [Number.MIN_VALUE,2**-1022,2**970]){
        for(const k of [0.25,0.5,0.75,1,3,2**20]){
            around(d,k,[-1,0,1],"extreme represented operands");
        }
    }
    return out;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/divisibility-tolerance-oracle.json', import.meta.url)), JSON.stringify(generateDivisibilityToleranceOracle()) + '\n');
