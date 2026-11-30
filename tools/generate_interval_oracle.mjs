#!/usr/bin/env node
// Independent exact indexed-progression and decimal range oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateIntervalOracle() {
    // All finite binary64 values are exact integers in units of 2^-1074.
    // Compute the indexed progression in that grid, then round each
    // mathematical term independently by exact integer division.
    const view=new DataView(new ArrayBuffer(8));
    const bits=x=>{view.setFloat64(0,x,false);return view.getBigUint64(0,false)};
    const value=b=>{view.setBigUint64(0,b,false);return view.getFloat64(0,false)};
    const hex=b=>b.toString(16).padStart(16,'0');
    const sign=1n<<63n, mask=(1n<<52n)-1n, inf=0x7ff0000000000000n;
    function units(b){
        const e=Number((b>>52n)&2047n);
        if(e===2047)throw Error('nonfinite input');
        const n=(b&mask)|(e?1n<<52n:0n);
        return (b&sign?-n:n)<<BigInt(e?e-1:0);
    }
    function roundedUnits(n){
        const s=n<0n?sign:0n;
        if(n<0n)n=-n;
        if(n<=mask)return s|n;
        let shift=Math.max(0,n.toString(2).length-53);
        const scale=1n<<BigInt(shift);
        let q=n/scale;
        const rem=n%scale;
        if(2n*rem>scale||(2n*rem===scale&&(q&1n)))++q;
        if(q===1n<<53n){q>>=1n;++shift;}
        if(shift>=2046)return s|inf;
        return s|(BigInt(shift+1)<<52n)|(q-(1n<<52n));
    }
    const float=[],integer={},seenFloat=new Set();
    function appendFloat(a,b,c,label,limit=20){
        if(![a,b,c].every(Number.isFinite))throw Error('fixture requires finite operands');
        const encoded=[bits(a),bits(b),bits(c)];
        const key=encoded.map(hex).join('/');
        if(seenFloat.has(key))return;
        seenFloat.add(key);
        const [start,end,step]=encoded.map(units);
        if(step===0n||(start<end&&step<0n)||(start>end&&step>0n)){
            float.push([...encoded.map(hex),[],'invalid',label]);
            return;
        }
        const result=[];
        let previous=start,status='prefix';
        // At index zero retain the sign of the original zero. For later
        // terms the exact mathematical zero has positive sign.
        for(let i=0;i<limit;++i){
            const rounded=i===0?encoded[0]:roundedUnits(start+BigInt(i)*step);
            if((rounded&~sign)===inf){status='end';break;}
            const actual=units(rounded);
            if(i!==0&&actual===previous){status='stagnation';break;}
            if(step>0n?actual>end:actual<end){status='end';break;}
            result.push(hex(rounded));
            if(actual===end){status='end';break;}
            previous=actual;
        }
        float.push([...encoded.map(hex),result,status,label]);
    }
    for(const [a,b,c,label] of [
        [0,1,0.1,'decimal-looking step'],[1,0,-0.1,'descending decimal-looking step'],
        [-0,0,1,'signed zero singleton'],[0,-0,-1,'opposite zero singleton'],
        [-0,1,0.5,'initial signed zero'],[1,-0,-0.5,'exact zero endpoint'],
        [0,1,0,'zero step'],[0,1,-0,'negative zero step'],
        [0,1,-1,'wrong ascending direction'],[1,0,1,'wrong descending direction'],
        [-Number.MAX_VALUE,Number.MAX_VALUE,Number.MAX_VALUE,'intermediate index product overflow'],
        [Number.MAX_VALUE,-Number.MAX_VALUE,-Number.MAX_VALUE,'descending intermediate product overflow'],
        [Number.MAX_VALUE/2,Number.MAX_VALUE,Number.MAX_VALUE,'positive overflow beyond endpoint'],
        [-Number.MAX_VALUE/2,-Number.MAX_VALUE,-Number.MAX_VALUE,'negative overflow beyond endpoint'],
        [0,Number.MAX_VALUE,0.1,'bounded lazy prefix'],[0,-Number.MAX_VALUE,-0.1,'descending lazy prefix'],
    ])appendFloat(a,b,c,label);
    // Construct exact or adjacent-to-half-ULP steps around exponent
    // transitions. This distinguishes both tie parity and late stagnation
    // from a progression that feeds rounded output back into its state.
    for(const exponent of [-1074,-1073,-1023,-1022,-1021,-500,-1,0,1,52,53,500,1022]){
        const center=2**exponent;
        const ulp=2**Math.max(-1074,exponent-52);
        for(const offset of [0n,1n,2n]){
            const a=value(bits(center)+offset);
            const end=value(bits(center)+12n);
            const half=ulp/2;
            const increments=new Set([ulp,ulp*1.5,ulp*2.5,ulp*3,half]);
            if(half>0){
                increments.add(value(bits(half)+1n));
                increments.add(value(bits(half)-1n));
            }
            for(const step of increments){
                if(!step)continue;
                appendFloat(a,end,step,'ascending ULP transition');
                appendFloat(-a,-end,-step,'descending ULP transition');
            }
        }
        if(bits(center)>3n){
            const a=value(bits(center)+3n),end=value(bits(center)-3n);
            appendFloat(a,end,-ulp,'descending binade crossing');
            appendFloat(-a,-end,ulp,'ascending negative binade crossing');
        }
    }
    let seed=0x4fe9b301;
    function next(){seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0;}
    for(let i=0;i<48;i++){
        const exponent=next()%2001-1000;
        const a=(1+next()*2**-32)*2**exponent;
        const step=(1+next()*2**-32)*2**(exponent-52+(next()%6));
        const count=1+next()%10;
        const end=a+step*count;
        if(Number.isFinite(end)){
            appendFloat(a,end,step,'sampled adjacent values');
            appendFloat(-a,-end,-step,'sampled negative adjacent values');
        }
    }
    for(const width of [32,64]){
        const max=(1n<<BigInt(width-1))-1n,min=-max-1n;
        const rows=[],seen=new Set();
        function append(a,b,s,label,limit=20){
            if([a,b,s].some(x=>x<min||x>max))throw Error('out of native range');
            const args=[a,b,s].map(String),key=args.join('/');
            if(seen.has(key))return;
            seen.add(key);
            if(!s||(a<b&&s<0n)||(a>b&&s>0n)){rows.push([...args,[],'invalid',label]);return;}
            const result=[];let status='prefix';
            for(let i=0;i<limit;++i){
                const x=a+BigInt(i)*s;
                if(x<min||x>max||(s>0n?x>b:x<b)){status='end';break;}
                result.push(String(x));
                if(x===b){status='end';break;}
            }
            rows.push([...args,result,status,label]);
        }
        for(const a of [min,min+1n,min+7n,-7n,-1n,0n,1n,7n,max-7n,max-1n,max]){
            append(a,a,1n,'singleton');
            append(a,a,-1n,'descending singleton');
            append(a,a,0n,'invalid singleton step');
            for(const step of [min,min+1n,-7n,-2n,-1n,1n,2n,7n,max-1n,max]){
                append(a,step<0n?min:max,step,'native extreme step');
                const b=a+step*3n;
                if(b>=min&&b<=max){
                    append(a,b,step,'reachable endpoint');
                    const near=b+(step>0n?-1n:1n);
                    if(near>=min&&near<=max)append(a,near,step,'endpoint immediately before term');
                }
            }
        }
        append(min,max,-1n,'invalid direction');
        append(max,min,1n,'invalid direction');
        integer[width]=rows;
    }
    // Range endpoints use decimal semantics. Rank each independently
    // constructed group by its exact decimal value, preserving lexemes
    // and original numeric types in clamp results.
    const ranges=[
        [
            ['string','-1e999999999999999999999999',0],
            ['string','-1e999999999999999999999998',1],
            ['int','-1',2],['float',hex(bits(-1)),2],
            ['string','-1e-999999999999999999999999',3],
            ['int','0',4],['float',hex(bits(-0)),4],['string','-0.000e999',4],
            ['string','1e-999999999999999999999999',5],
            ['float',hex(bits(0.1)),6],['string','0.1000',6],
            ['float',hex(bits(0.3)),7],['string','0.3000',7],
            ['float',hex(bits(0.1+0.2)),8],['string','0.30000000000000004',8],
            ['int','1',9],['string','1.00e0',9],['float',hex(bits(1)),9],
            ['string','1e999999999999999999999998',10],
            ['string','1e999999999999999999999999',11],
        ],
        [
            ['float',hex(bits(-Number.MAX_VALUE)),0],
            ['string','-1.7976931348623157e308',0],
            ['float',hex(bits(-Number.MIN_VALUE)),1],
            ['string','-5e-324',1],
            ['float',hex(bits(-0)),2],['float',hex(bits(0)),2],['int','0',2],
            ['string','4e-324',3],
            ['float',hex(bits(Number.MIN_VALUE)),4],['string','5e-324',4],
            ['float',hex(bits(Number.MAX_VALUE)),5],['string','1.7976931348623157e308',5],
        ],
        [
            ['string','9007199254740991',0],['float',hex(bits(9007199254740991)),0],
            ['string','9007199254740992',1],['float',hex(bits(9007199254740992)),1],
            ['string','9007199254740993',2],
            ['string','9007199254740994',3],['float',hex(bits(9007199254740994)),3],
            ['string','1000000000000000100',4],['float',hex(bits(1000000000000000100)),4],
            ['string','1000000000000000128',5],
        ],
        [
            ['int','-3',0],['int','-1',1],['int','0',2],['int','1',3],['int','3',4],
        ],
        [
            ['float',hex(bits(-3)),0],['float',hex(bits(-1)),1],['float',hex(bits(-0)),2],
            ['float',hex(bits(0)),2],['float',hex(bits(1)),3],['float',hex(bits(3)),4],
        ],
    ];
    return {float,integer,ranges};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/interval-oracle.json', import.meta.url)), JSON.stringify(generateIntervalOracle()) + '\n');
