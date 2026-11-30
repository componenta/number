#!/usr/bin/env node
// Independent BigInt rational binary64 oracle. Native floats select input bits only.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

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
    const arithmetic=[];
    for(const [a,b] of pairs.values())for(const op of ['add','subtract','multiply','divide','remainder'])arithmetic.push([op,a,b,expected(op,a,b)]);
    const parityBits=new Set([
        ...[0,-0,1,-1,2,-2,3,-3,4,-4,6,-6,0.5,-0.5,1.5,-1.5,unit,-unit,minimum,-minimum,maximum,-maximum,
            2**31-1,2**31,2**31+1,2**32-1,2**32,2**32+1,2**52-1,2**52-0.5,2**52,2**52+1,
            2**53-1,2**53,2**53+2,-(2**52+1),-(2**53-1),-(2**53+2),2**63,-(2**63)].map(encode),
    ]);
    for(let i=0;i<24;i++)parityBits.add(randomBits());
    const parity=[...parityBits].map(bits=>{const [n,d]=decode(bits);return [bits,n%d===0n?Number(magnitude(n/d)%2n):null];});
    return {arithmetic,parity};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/binary64-basic-oracle.json', import.meta.url)), JSON.stringify(binary64Oracle()) + '\n');
