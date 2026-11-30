#!/usr/bin/env node
// Independent exact decimal rounding and binary64 encoding oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateRoundingOracle() {
    // Decimal interpretation of the shortest round-trip representation.
    // Quantization is exact BigInt rational arithmetic; conversion to
    // binary64 uses an independent IEEE encoding, not native Math.round.
    const view=new DataView(new ArrayBuffer(8));
    const bits=x=>{view.setFloat64(0,x,false);return view.getBigUint64(0,false)};
    const number=x=>{view.setBigUint64(0,x,false);return view.getFloat64(0,false)};
    const hex=x=>x.toString(16).padStart(16,'0');
    const modes=['HalfAwayFromZero','HalfTowardsZero','HalfEven','HalfOdd','TowardsZero','AwayFromZero','NegativeInfinity','PositiveInfinity'];
    const power10=e=>10n**BigInt(e);
    function roundBinary(n,d,negative){
        const sign=negative?1n<<63n:0n;
        if(!n)return hex(sign);
        let order=n.toString(2).length-d.toString(2).length;
        if(order>=0?n<(d<<BigInt(order)):(n<<BigInt(-order))<d)--order;
        if(order>1023)return null;
        if(order< -1075)return hex(sign);
        let scale=Math.max(-1074,order-52);
        if(scale<0)n<<=BigInt(-scale);else d<<=BigInt(scale);
        let q=n/d;
        const twice=2n*(n%d);
        if(twice>d||(twice===d&&(q&1n)))++q;
        if(q===1n<<53n){q>>=1n;++scale;}
        if(q<1n<<52n)return hex(sign|q);
        const biased=scale+1075;
        if(biased>=2047)return null;
        return hex(sign|(BigInt(biased)<<52n)|(q-(1n<<52n)));
    }
    function expected(x,p,mode){
        const negative=(bits(x)>>63n)!==0n;
        if(x===0)return hex(bits(x));
        const [mantissa,exponent='0']=Math.abs(x).toString().split('e');
        const [whole,fraction='']=mantissa.split('.');
        const n=BigInt(whole+fraction);
        const e=Number(exponent)-fraction.length+p;
        const numerator=e>=0?n*power10(e):n;
        const denominator=e<0?power10(-e):1n;
        let q=numerator/denominator;
        const remainder=numerator%denominator, twice=2n*remainder;
        if(remainder!==0n){
            let up;
            switch(mode){
                case 'TowardsZero':up=false;break;
                case 'AwayFromZero':up=true;break;
                case 'NegativeInfinity':up=negative;break;
                case 'PositiveInfinity':up=!negative;break;
                case 'HalfAwayFromZero':up=twice>=denominator;break;
                case 'HalfTowardsZero':up=twice>denominator;break;
                case 'HalfEven':up=twice>denominator||(twice===denominator&&(q&1n)!==0n);break;
                case 'HalfOdd':up=twice>denominator||(twice===denominator&&(q&1n)===0n);break;
                default:throw Error(mode);
            }
            if(up)++q;
        }
        return p>=0?roundBinary(q,power10(p),negative):roundBinary(q*power10(-p),1n,negative);
    }
    const rows={ties:[],boundaries:[],random:[]},seen=new Set();
    function append(group,x,p,selected=modes){
        if(!Number.isFinite(x))return;
        for(const mode of selected){
            const key=[hex(bits(x)),p,mode].join('/');
            if(seen.has(key))continue;
            seen.add(key);
            rows[group].push([hex(bits(x)),p,mode,expected(x,p,mode)]);
        }
    }
    function neighbors(group,x,p){
        const center=bits(x);
        for(const offset of [-1n,0n,1n]){
            if(center+offset<0n||center+offset>=0x7ff0000000000000n)continue;
            const y=number(center+offset);
            append(group,y,p);
            append(group,-y,p);
        }
    }
    // Even/odd integer buckets, scale changes, carries and negative zero.
    for(const p of [-308,-100,-2,-1,0,1,2,15,100,308,323]){
        for(const q of [0,1,2,9]){
            const x=Number(`${q*10+5}e${-p-1}`);
            if(x>0)neighbors('ties',x,p);
        }
    }
    for(const x of [0,-0,Number.MIN_VALUE,number(2n),number(0x000fffffffffffffn),
        number(0x0010000000000000n),Number.MAX_VALUE,0.1+0.2,0.9999999999999999,
        1.0000000000000002,2**53,1e20,1e-100]){
        for(const p of [x===0?0:-Math.floor(Math.log10(Math.abs(x)))-2,
            x===0?1:-Math.floor(Math.log10(Math.abs(x))),
            x===0?-1:-Math.floor(Math.log10(Math.abs(x)))+16,-350,350]){
            append('boundaries',x,p);append('boundaries',-x,p);
        }
    }
    let seed=0x9b7cace1;
    const next=()=>{seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0};
    for(let i=0;i<96;i++){
        const x=number((BigInt(next())<<32n)|BigInt(next()));
        if(!Number.isFinite(x)||x===0)continue;
        const p=-Math.floor(Math.log10(Math.abs(x)))+(next()%24)-5;
        append('random',x,p,[modes[i%modes.length],modes[(i+4)%modes.length]]);
    }
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/float-rounding-oracle.json', import.meta.url)), JSON.stringify(generateRoundingOracle()) + '\n');
