#!/usr/bin/env node
// Independent exact BigInt boundary expectations; no library implementation imports.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateBoundaryOracle() {
    const widths={};
    const encode = value => {
        const view=new DataView(new ArrayBuffer(8));
        view.setFloat64(0,value,false);
        return view.getBigUint64(0,false);
    };
    const hex=x=>x.toString(16).padStart(16,'0');
    const compare=(integer,bits)=>{
        const biased=Number((bits>>52n)&2047n);
        let significand=(bits&((1n<<52n)-1n))|(biased?1n<<52n:0n);
        if(bits>>63n)significand=-significand;
        const scale=biased?biased-1075:-1074;
        const lhs=scale<0?integer<<BigInt(-scale):integer;
        const rhs=scale<0?significand:significand<<BigInt(scale);
        return lhs<rhs?-1:lhs>rhs?1:0;
    };
    const floor=(count,rate)=>{
        const [mantissa,exp='0']=rate.split(/[eE]/);
        const [whole,fraction='']=mantissa.split('.');
        let numerator=count*BigInt(whole+fraction);
        const scale=Number(exp)-fraction.length-2;
        return scale<0?numerator/10n**BigInt(-scale):numerator*10n**BigInt(scale);
    };
    // Inputs discovered by independent rational sampling around integer
    // percentage boundaries; the exact result is recomputed with BigInt.
    const small=[
        ['293786941','5.967852396815691'],['341741634','45.095090462404706'],
        ['410','44.8780487804878'],['6936','74.35121107266436'],
        ['336335418','21.69028062337461'],['2916','44.06721536351166'],
        ['1880987762','32.93634203878462'],['425967451','76.9456441403078'],
        ['5222','42.16775181922635'],
    ];
    const large=[
        ['1839549993123116268','77.36715650938646'],['4573970317761001388','40.694080394838544'],
        ['4072320499242275073','96.49747378286861'],['1839549993123116268','77.36715650938645'],
        ['1839549993123116268','77.36715650938648'],['6144284125840370720','60.19925053622575'],
        ['1587394780189170','93.34147144336205'],['2897849062561172','49.216699800293036'],
        ['4140534049731485','82.73076163695104'],['4698181012680770','38.9568517857477'],
        ['8235168735276491','41.52977337150411'],['8601947481452647','46.7160497033106'],
        ['6959302651776393','84.5281928089393'],['8041823458739782','86.97936214380734'],
        ['8203735710287725','79.62761568618015'],['6870871393067760','29.030234358680524'],
        ['7372446834313897','40.49303661061275'],['448210776861438','91.89106808906853'],
        ['90190532610062287','0.4945510350139055'],['351289924388381879','1.1281400780933803'],
        ['52000432392516556','5.586151670248168'],
    ];
    let state=0x6a2d2a7f;
    const next=()=>{
        state^=state<<13;state^=state>>>17;state^=state<<5;return state>>>0;
    };
    for(const width of [32,64]){
        const max=(1n<<BigInt(width-1))-1n,min=-max-1n;
        const integers=new Set([min,min+1n,min+2n,-3n,-2n,-1n,0n,1n,2n,3n,max-2n,max-1n,max]);
        if(width===64)for(const exp of [52,53,54,60,62]){
            const center=1n<<BigInt(exp);
            for(const delta of [-3n,-2n,-1n,0n,1n,2n,3n]){
                integers.add(center+delta);integers.add(-center+delta);
            }
        }
        for(let i=0;i<36;i++)integers.add(BigInt.asIntN(width,(BigInt(next())<<32n)|BigInt(next())));
        const comparison=new Map();
        const append=(integer,bits)=>{
            if(bits<0n||bits>=(1n<<64n)||((bits>>52n)&2047n)===2047n)return;
            const key=`${integer}:${hex(bits)}`;
            comparison.set(key,[String(integer),hex(bits),compare(integer,bits)]);
        };
        for(const integer of integers){
            const center=encode(Number(integer));
            for(const delta of [-1n,0n,1n])append(integer,center+delta);
        }
        for(const integer of [min,-1n,0n,1n,max]){
            for(const bits of [0n,1n,0x8000000000000000n,0x8000000000000001n,
                0x0010000000000000n,0x8010000000000000n,0x7fefffffffffffffn,0xffefffffffffffffn,
                encode(Number(max)+1),encode(Number(min)*2),encode(Number(max)*2),encode(-0.5),encode(0.5)]){
                append(integer,bits);
            }
        }
        const percentages=(width===32?small:[...small,...large]).map(([n,p])=>[n,p,String(floor(BigInt(n),p))]);
        for(const n of [0n,1n,max-1n,max]){
            for(const p of ['5e-324','1e-310','1e-18','0.0001','0.1234','99.99999999999999','100']){
                percentages.push([String(n),p,String(floor(n,p))]);
            }
        }
        widths[width]={comparison:[...comparison.values()],percentage:percentages};
    }
    return widths;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/native-boundary-oracle.json', import.meta.url)), JSON.stringify(generateBoundaryOracle()) + '\n');
