#!/usr/bin/env node
// Independent BigInt oracle: binary search for integer roots, rational midpoint comparisons.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function linearBinaryCases(){
    // Exercise both supported signed native widths without assuming
    // how the implementation chooses its chunks. Exact BigInt sums
    // and differences are canonical, including cancellation to zero.
    const rows=[],seen=new Set();
    function append(a,b){
        if(a<b)[a,b]=[b,a];
        const key=a.toString(2)+':'+b.toString(2);
        if(seen.has(key))return;
        seen.add(key);
        rows.push([a.toString(2),b.toString(2),(a+b).toString(2),(a-b).toString(2)]);
    }
    for(const width of [1,29,30,31,32,61,62,63,64,65,90,120,124,125,186,248,512,1024,2098,4200]){
        const edge=1n<<BigInt(width);
        for(const [a,b] of [
            [edge-1n,edge-1n],[edge-1n,1n],[edge,1n],
            [edge+1n,edge-1n],[edge,edge],[edge,0n],
            [edge+1n,edge/2n+1n],[edge*2n-1n,edge-1n],
            [edge*edge-1n,edge-1n],[edge*edge,edge-1n],
        ])append(a,b);
    }
    // Mixed nonzero chunks and carries passing through all-one words.
    let seed=0x5b7c1af3;
    const next=()=>{seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0};
    function random(length){let n=1n;for(let i=1;i<length;++i)n=(n<<1n)|BigInt(next()&1);return n}
    for(const width of [30,31,62,63,64,128,256,512,1024,2098]){
        for(let i=0;i<4;i++)append(random(width),random(1+next()%width));
    }
    return rows;
}

function generateDyadicOracle(){
    const rows={unsigned:[],sum:[],product:[],magnitude:[],productBound:[],rootBound:[],ratio:[],root:[],decompose:{"32":[],"64":[]},division:[]};
    const bits=n=>n.toString(2);
    const abs=n=>n<0n?-n:n;
    const dy=(n,e)=>{
        if(!n)return [0,"0",0];
        const b=bits(abs(n)),t=b.replace(/0+$/,"");
        return [n<0n?-1:1,t,e+b.length-t.length];
    };
    const raw=(n,e)=>!n?[0,"0",0]:[n<0n?-1:1,bits(abs(n)),e];
    const coeff=a=>BigInt(a[0])*BigInt("0b"+a[1]);
    const sum=terms=>{
        const scale=Math.min(...terms.map(t=>t[2]));
        return dy(terms.reduce((s,t)=>s+(coeff(t)<<BigInt(t[2]-scale)),0n),scale);
    };
    const cmp=(a,b)=>sum([a,[-b[0],b[1],b[2]]])[0];
    const intRoot=(n,degree=2)=>{
        let lo=0n,hi=1n<<BigInt(Math.ceil(bits(n).length/degree)+1),d=BigInt(degree);
        while(lo+1n<hi){const mid=(lo+hi)/2n;if(mid**d<=n)lo=mid;else hi=mid;}
        return lo;
    };
    const productBound=(a,b,p,up)=>{
        const n=coeff(a)*coeff(b),e=a[2]+b[2],discard=Math.max(0,bits(n).length-p),den=1n<<BigInt(discard);
        let q=n/den;if(up&&n%den!==0n)q++;
        return dy(q,e+discard);
    };
    const rootBound=(a,p,up)=>{
        const n=coeff(a),e=a[2],scale=Math.floor((bits(n).length-1+e)/2)-(p-1);
        const shift=e-2*scale;if(shift<0)throw Error("negative shift");
        const rad=n<<BigInt(shift);let q=intRoot(rad);if(up&&q*q!==rad)q++;
        return dy(q,scale);
    };
    const hex=n=>n.toString(16).padStart(16,"0");
    const ratio=(a,b,degree)=>{
        let n=abs(coeff(a)),d=coeff(b),sign=coeff(a)<0n?1n<<63n:0n;
        const shift=a[2]-b[2];if(shift>=0)n<<=BigInt(shift);else d<<=BigInt(-shift);
        if(!n)return hex(0n);
        let top=bits(n).length-bits(d).length;
        if(top>=0?n<(d<<BigInt(top)):(n<<BigInt(-top))<d)--top;
        let e=Math.floor(top/degree);
        if(e>1023)return hex(sign|0x7ff0000000000000n);
        if(e<-1075)return hex(sign);
        let scale=Math.max(-1074,e-52);
        if(scale>=0)d<<=BigInt(scale*degree);else n<<=BigInt(-scale*degree);
        let q=degree===1?n/d:intRoot(n/d,degree);
        const diff=n*(2n**BigInt(degree))-d*(2n*q+1n)**BigInt(degree);
        if(diff>0n||(diff===0n&&(q&1n)))q++;
        if(q===1n<<53n){q>>=1n;scale++;}
        if(q<1n<<52n)return hex(sign|q);
        if(scale+1075>=2047)return hex(sign|0x7ff0000000000000n);
        return hex(sign|(BigInt(scale+1075)<<52n)|(q-(1n<<52n)));
    };
    let state=0x377e39ca;
    const next=()=>{state^=state<<13;state^=state>>>17;state^=state<<5;return state>>>0};
    const random=length=>{let n=1n;for(let i=1;i<length;i++)n=n*2n+BigInt(next()&1);return n;};
    const ns=[0n,1n,2n,3n,4n,7n,8n,15n,16n,17n];
    for(const p of [14,15,16,29,30,31,44,45,46,52,53,54,63,64,65,127,128,129,255]){
        ns.push((1n<<BigInt(p))-1n,1n<<BigInt(p),(1n<<BigInt(p))+1n);
    }
    const unsignedPair=(a,b)=>rows.unsigned.push([bits(a),bits(b),bits(a+b),bits(a*b),a<b?-1:a>b?1:0,bits(abs(a-b))]);
    for(let i=0;i<ns.length;i++){unsignedPair(ns[i],ns[(i*7+3)%ns.length]);if(i%4===0)unsignedPair(ns[i],ns[i]);}
    for(let i=0;i<16;i++)unsignedPair(random(1+next()%200),random(1+next()%200));
    const terms=[
        [raw(0n,0),raw(0n,0)],[raw(1n,-1074),raw(-1n,-1074)],
        [raw(1n,1023),raw(-1n,-1074)],[raw(-1n,1023),raw(1n,-1074)],
        [raw(2n,3),raw(-1n,4)],[raw(7n,-15),raw(-2n,-14),raw(-3n,-15)],
        [raw(1n,-1074),raw(1n,1023),raw(-1n,1023)],
    ];
    for(let i=0;i<24;i++)terms.push([raw(random(1+next()%110)*(i%2?-1n:1n),next()%201-100),raw(random(1+next()%110)*(i%3?-1n:1n),next()%201-100)]);
    for(const t of terms){
        rows.sum.push([t,sum(t)]);
        const [a,b]=t;
        rows.product.push([a,b,dy(coeff(a)*coeff(b),a[2]+b[2])]);
        const x=[Math.abs(a[0]),a[1],a[2]],y=[Math.abs(b[0]),b[1],b[2]];
        rows.magnitude.push([x,y,cmp(x,y)]);
    }
    rows.magnitude.push([[1,"1",1],[1,"10",0],0],[[1,"11",-2],[1,"110",-3],0]);
    for(const p of [1,2,3,4,7,8,14,15,16,31,32,53,64,128]){
        const pairs=[
            [raw(1n,-3),raw(1n,2)],[raw((1n<<BigInt(p))-1n,-p),raw(3n,2)],
            [raw((1n<<BigInt(p))+1n,-p-2),raw((1n<<BigInt(p))+3n,3)],
            [raw(2n<<BigInt(p),-p),raw(4n,-1)],[raw(random(p),-p),raw(random(p),p-4)],
        ];
        for(const [a,b] of pairs)for(const up of [false,true])rows.productBound.push([a,b,p,up,productBound(a,b,p,up)]);
        for(const a of [raw(1n,-3),raw(1n,4),raw((1n<<BigInt(p))-1n,-p),raw(random(p),p-7)])
            for(const up of [false,true])rows.rootBound.push([a,p,up,rootBound(a,p,up)]);
    }
    for(const width of [32,64]){
        const min=-(1n<<BigInt(width-1)),max=-min-1n;
        for(const n of [0n,1n,-1n,2n,-2n,3n,-3n,7n,min,min+1n,max,max-1n,1n<<BigInt(width-2),-(1n<<BigInt(width-2))])
            rows.decompose[width].push(["int",String(n),dy(n,0)]);
    }
    const floats=new Set([0n,1n,2n,3n,0xfffffffffffffn,0x10000000000000n,0x10000000000001n,0x3ff0000000000000n,0x3ff0000000000001n,0x7fefffffffffffffn,0x8000000000000000n,0x8000000000000001n,0xc340000000000001n,0xffefffffffffffffn]);
    for(let i=0;i<28;i++){let b=(BigInt(next())<<32n)|BigInt(next());if(((b>>52n)&2047n)===2047n)b^=1n<<52n;floats.add(b)}
    for(const b of floats){
        const sign=b>>63n?-1n:1n,biased=Number((b>>52n)&2047n);
        const n=(b&((1n<<52n)-1n))|(biased?1n<<52n:0n);
        for(const width of [32,64])rows.decompose[width].push(["float",hex(b),dy(sign*n,biased?biased-1075:-1074)]);
    }
    const appendRatio=(a,b)=>rows.ratio.push([a,b,ratio(a,b,1)]);
    const appendRoot=(a,b,degree)=>rows.root.push([a,b,degree,ratio(a,b,degree)]);
    for(const e of [-1076,-1075,-1074,-1023,-1022,-53,0,1,1023,1024]){
        for(const n of [1n,3n,(1n<<53n)-1n,(1n<<53n)+1n]){
            appendRatio(raw(n,e),raw(1n,0));
            appendRatio(raw(-n,e),raw(3n,1));
        }
    }
    // Construct exact halfway points on binary64 grids, perturb the
    // rational numerator by one bit on either side, and square/cube
    // the exact midpoint rather than rounding a native square root.
    for(const scale of [-1074,-1073,-1022-52,-53,0,971]){
        for(const q of [0n,1n,2n,(1n<<52n),(1n<<52n)+1n,(1n<<53n)-1n]){
            const midpoint=2n*q+1n;
            for(const delta of [-1n,0n,1n]){
                const a=raw(midpoint*32n+delta,scale-6);
                appendRatio(a,raw(1n,0));
                for(const degree of [2,3]){
                    const power=midpoint**BigInt(degree);
                    appendRoot(raw(power*32n+delta,(scale-1)*degree-5),raw(1n,0),degree);
                }
            }
        }
    }
    // Non-unit denominator and large coefficients with distinct scales.
    for(let i=0;i<16;i++){
        const a=raw(random(30+next()%160),next()%1001-500),b=raw(random(1+next()%125),next()%501-250);
        appendRatio(a,b);appendRoot(a,b,2);appendRoot(a,b,3);
    }
    function commonFactorRatios(appendRatio,raw){
        // Exact cancellation, including factors larger than either native
        // integer width, and both sides of an exact binary64 midpoint.
        for(const factor of [3n,(1n<<63n)-25n,(1n<<127n)-1n]){
            for(const n of [3n,(1n<<52n)+1n]){
                for(const scale of [-1075,-1074,-52,0,971,1024]){
                    for(const sign of [1n,-1n]){
                        appendRatio(raw(sign*n*factor,scale),raw(factor,0));
                    }
                }
            }
        }
        const factor=(1n<<127n)-1n;
        for(const q of [1n,2n,(1n<<52n),(1n<<52n)+1n]){
            for(const delta of [-1n,0n,1n]){
                for(const sign of [1n,-1n]){
                    appendRatio(raw(sign*((2n*q+1n)*8n*factor+delta),-56),raw(factor,0));
                }
            }
        }
    }
    commonFactorRatios(appendRatio,raw);
    appendRatio(raw(0n,0),raw(3n,7));
    appendRoot(raw(0n,0),raw(3n,7),2);
    appendRoot(raw(0n,0),raw(3n,7),3);
    function divisionVectors(){
        const rows=[],seen=new Set();
        function append(n,d){
            const bits=x=>x.toString(2),key=bits(n)+":"+bits(d);
            if(seen.has(key))return;seen.add(key);
            rows.push([bits(n),bits(d),bits(n/d),bits(n%d)]);
        }
        // Cover both native widths, leading zero quotient bits, a remainder
        // of zero, and exact subtraction versus one-bit-lower numerators.
        for(const width of [1,15,16,30,31,32,52,53,62,63,64,127,128,255,512,1024,2150]){
            const d=(1n<<BigInt(width))+1n;
            for(const q of [0n,1n,7n,(1n<<15n)+1n]){
                for(const r of [0n,d-1n,d/2n])append(d*q+r,d);
            }
            append((1n<<BigInt(width))-1n,1n);
            append((1n<<BigInt(width))-1n,3n);
        }
        let seed=0x5cfab7a1;
        const next=()=>{seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0};
        const random=len=>{let n=1n;for(let i=1;i<len;i++)n=(n<<1n)|BigInt(next()&1);return n};
        for(let i=0;i<32;i++){
            const d=random(1+next()%128),q=random(1+next()%256);
            append(d*q+BigInt(next())%d,d);
        }
        return rows;
    }
    rows.division=divisionVectors();
    rows.linear=linearBinaryCases();
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/dyadic-oracle.json', import.meta.url)), JSON.stringify(generateDyadicOracle()) + '\n');
