#!/usr/bin/env node
// Independent exact integer/rational binary64 power oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function nativePowerOracle(){
    // Only the explicit float conversion uses Number. All expected
    // arithmetic is computed from exact integers/rationals.
    function ratioBits(n,d,negative,degree=1){
        const sign=negative?1n<<63n:0n;
        const hex=b=>b.toString(16).padStart(16,'0');
        if(n===0n)return ['float',hex(sign)];
        const length=x=>x.toString(2).length;
        let order=length(n)-length(d);
        if(order>=0?n<(d<<BigInt(order)):(n<<BigInt(-order))<d)--order;
        const e=Math.floor(order/degree);
        if(e>1023)return ['overflow',null];
        if(e< -1075)return ['float',hex(sign)];
        let scale=Math.max(-1074,e-52);
        if(scale<0)n<<=BigInt(-scale*degree);else d<<=BigInt(scale*degree);
        let q;
        if(degree===1){
            q=n/d;
        }else{
            // Exact integer root by binary search on the output grid,
            // independent of PHP's root estimates and interval powers.
            let lo=0n,hi=1n<<53n;
            const integer=n/d;
            while(lo+1n<hi){
                const mid=(lo+hi)/2n;
                if(mid**BigInt(degree)<=integer)lo=mid;else hi=mid;
            }
            q=lo;
        }
        const difference=n*2n**BigInt(degree)-d*(2n*q+1n)**BigInt(degree);
        if(difference>0n||(difference===0n&&(q&1n)!==0n))++q;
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
    function fractionalPower(a,n,degree){
        if(a<0n)return ['domain',null];
        if(a===0n)return n<0?['division_by_zero',null]:['float','0000000000000000'];
        const magnitude=a**BigInt(Math.abs(n));
        return n>0?ratioBits(magnitude,1n,false,degree):ratioBits(1n,magnitude,false,degree);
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
        const groups={ordinary:[],range:[],huge:[],fractional:[]};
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
        const fractionalBases=[min,-3n,0n,1n,2n,3n,max-1n,max];
        if(width===64)fractionalBases.push(2n**53n+1n,-(2n**53n+1n),
            1191210932583986518n,6604564078920482557n,2616647530547758253n,(2n**27n+1n)**2n);
        for(const a of new Set(fractionalBases)){
            for(const degree of [2,4]){
                for(const n of [-3,-1,1,3]){
                    groups.fractional.push([String(a),String(n/degree),'float',
                        fractionalPower(a,n,degree),fractionalPower(BigInt(Number(a)),n,degree)]);
                }
            }
        }
        result[width]=groups;
    }
    return result;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/native-power-oracle.json', import.meta.url)), JSON.stringify(nativePowerOracle()) + '\n');
