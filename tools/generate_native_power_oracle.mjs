#!/usr/bin/env node
// Independent exact integer/rational binary64 power oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function nativePowerOracle(){
    // Only the explicit float conversion uses Number. All expected
    // arithmetic is computed from exact integers/rationals.
    function ratioBits(n,d,negative){
        const sign=negative?1n<<63n:0n;
        const hex=b=>b.toString(16).padStart(16,'0');
        if(n===0n)return ['float',hex(sign)];
        const length=x=>x.toString(2).length;
        let e=length(n)-length(d);
        if(e>=0?n<(d<<BigInt(e)):(n<<BigInt(-e))<d)--e;
        if(e>1023)return ['overflow',null];
        if(e< -1075)return ['float',hex(sign)];
        let scale=Math.max(-1074,e-52);
        if(scale<0)n<<=BigInt(-scale);else d<<=BigInt(scale);
        let q=n/d;
        const remainder=n%d;
        if(2n*remainder>d||(2n*remainder===d&&(q&1n)!==0n))++q;
        if(q===1n<<53n){q>>=1n;++scale;}
        if(q<1n<<52n)return ['float',hex(sign|q)];
        const biased=scale+1075;
        if(biased>=2047)return ['overflow',null];
        return ['float',hex(sign|(BigInt(biased)<<52n)|(q-(1n<<52n)))];
    }
    function floatingPower(a,b){
        const abs=a<0n?-a:a;
        const negative=a<0n&&b%2n!==0n;
        if(b===0n)return ['float','3ff0000000000000'];
        if(abs===0n)return b<0n?['division_by_zero',null]:['float','0000000000000000'];
        if(abs===1n)return ['float',negative?'bff0000000000000':'3ff0000000000000'];
        const exponent=b<0n?-b:b;
        // |base|>=2. These bounds prove the result without materializing
        // a native-width maximum exponent or approximating logarithms.
        if(exponent>=1076n)return b>0n?['overflow',null]:['float',negative?'8000000000000000':'0000000000000000'];
        const magnitude=abs**exponent;
        return b>0n?ratioBits(magnitude,1n,negative):ratioBits(1n,magnitude,negative);
    }
    function checkedPower(a,b,min,max){
        if(b===0n)return ['int','1'];
        if(a===0n)return ['int','0'];
        if(a===1n)return ['int','1'];
        if(a===-1n)return ['int',b%2n===0n?'1':'-1'];
        if(b>=64n)return ['overflow',null];
        const value=a**b;
        return value<min||value>max?['overflow',null]:['int',String(value)];
    }
    const result={};
    for(const width of [32,64]){
        const min=-(1n<<BigInt(width-1)),max=-min-1n;
        const groups={ordinary:[],range:[],huge:[]};
        const seen=new Set();
        function add(group,a,b,kind){
            const key=[a,b,kind].join('/');
            if(seen.has(key))return;
            seen.add(key);
            const exponent=kind==='float'?BigInt(Number(b)):b;
            const value=kind==='int'&&exponent>=0n?checkedPower(a,exponent,min,max):floatingPower(a,exponent);
            const floatValue=floatingPower(BigInt(Number(a)),exponent);
            groups[group].push([String(a),String(b),kind,value,floatValue]);
        }
        const bases=[min,min+1n,-max,-3n,-1n,0n,1n,3n,max-1n,max];
        if(width===64)bases.push(-(2n**53n+1n),2n**53n-1n,2n**53n,2n**53n+1n,2n**53n+2n);
        for(const a of new Set(bases)){
            for(const b of [-3n,-2n,-1n,0n,1n,2n,3n]){
                add('ordinary',a,b,'int');
                add('ordinary',a,b,'float');
            }
        }
        const rangeBases=[min,min+1n,max,-max,2n,-2n];
        if(width===64)rangeBases.push(2n**53n+1n,-(2n**53n+1n));
        for(const a of new Set(rangeBases)){
            const order=(a<0n?-a:a).toString(2).length-1;
            const normalBoundary=Math.floor(1024/order);
            const zeroBoundary=Math.floor(1075/order);
            for(const offset of [-1,0,1]){
                add('range',a,BigInt(normalBoundary+offset),'float');
                add('range',a,BigInt(-zeroBoundary+offset),'float');
                add('range',a,BigInt(-zeroBoundary+offset),'int');
            }
        }
        for(const a of [-2n,-1n,0n,1n,2n]){
            for(const b of [min,min+1n,max-1n,max]){
                add('huge',a,b,'int');
                add('huge',a,b,'float');
            }
        }
        result[width]=groups;
    }
    return result;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/native-power-oracle.json', import.meta.url)), JSON.stringify(nativePowerOracle()) + '\n');
