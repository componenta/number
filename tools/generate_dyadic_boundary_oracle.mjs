#!/usr/bin/env node
// Independent exact dyadic rounding boundaries.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function rootEstimateVectors(){
    // Construct exact squared/cubed midpoints, retaining sticky bits
    // far beyond binary64's precision and independently shifting both
    // operands. The expected rounding follows the known output grid,
    // not the estimated native root or production bracketing algorithm.
    const raw=(n,e)=>[1,n.toString(2),e];
    const hex=n=>n.toString(16).padStart(16,'0');
    function gridBits(q,scale){
        if(!q)return hex(0n);
        const length=q.toString(2).length,top=length-1+scale;
        if(top>1023)return '7ff0000000000000';
        if(top< -1022)return hex(q<<BigInt(scale+1074));
        const significand=length>53?q>>BigInt(length-53):q<<BigInt(53-length);
        return hex((BigInt(top+1023)<<52n)|(significand-(1n<<52n)));
    }
    const rows=[];
    for(const [scale,q] of [
        [-1074,0n],[-1074,1n],[-1074,(1n<<52n)-1n],[-1074,1n<<52n],
        [-52,(1n<<52n)+1n],[-52,(1n<<53n)-1n],[971,(1n<<53n)-1n],
    ]){
        for(const [factor,shift] of [[1n,0],[(1n<<52n)+1n,-819],[(1n<<53n)+3n,819],[(1n<<1023n)+(1n<<511n)+17n,-513]]){
            for(const degree of [2,3]){
                for(const delta of [-1n,0n,1n]){
                    const n=16n*factor*(2n*q+1n)**BigInt(degree)+delta;
                    const rounded=q+(delta>0n||(delta===0n&&(q&1n))?1n:0n);
                    rows.push([raw(n,shift+(scale-1)*degree-4),raw(factor,shift),degree,gridBits(rounded,scale)]);
                }
            }
        }
    }
    return rows;
}

function rootSeedVectors(){
    // Calculate the expected directed root by exact integer binary
    // search. Near-square prefixes can round upward in a native sqrt;
    // their remaining digits must still participate in the final bound.
    const rows=[],seen=new Set();
    function append(n,e,p){
        const bits=n.toString(2);
        if(n<=0n||bits.length>p)return;
        const key=[bits,e,p].join(':');
        if(seen.has(key))return;
        seen.add(key);
        const scale=Math.floor((bits.length-1+e)/2)-p+1;
        const shift=e-2*scale;
        if(shift<0)throw Error('negative shift');
        const r=n<<BigInt(shift);
        let lo=0n,hi=1n<<BigInt(p+1);
        while(hi-lo>1n){
            const mid=(lo+hi)/2n;
            if(mid*mid<=r)lo=mid;else hi=mid;
        }
        for(const up of [false,true]){
            const q=lo+(up&&lo*lo!==r?1n:0n);
            const b=q.toString(2),t=b.replace(/0+$/,'');
            rows.push([[1,bits,e],p,up,[1,t,scale+b.length-t.length]]);
        }
    }
    for(const width of [15,31]){
        const edge=1n<<BigInt(width);
        for(const q of [edge-1n,edge-2n,edge/2n+1n,edge]){
            for(const delta of [-1n,0n,1n]){
                const n=q*q+delta;
                const len=n.toString(2).length;
                for(const e of [-1,0,1])append(n,e,len);
                append((n<<17n)|1n,0,128);
                append((n<<18n)|((1n<<18n)-1n),1,128);
            }
        }
        // Entire radicand fits one native seed, including both sides
        // of a change in the radicand's even padded length.
        for(const p of [width-1,width,width+1]){
            for(const n of [1n,3n,(1n<<BigInt(p))-1n]){
                append(n,0,p);append(n,-1,p);
            }
        }
    }
    // An odd root with more than 31 bits cannot be fully contained in
    // either native sqrt seed. For exact squares, the restoring
    // algorithm must accept equality at its final nonzero root bit.
    // The adjacent radicands distinguish an exact root from both
    // directed rounding decisions, including carry across a limb.
    for(const width of [16,32,33,53,63,64,127,255]){
        const edge=1n<<BigInt(width);
        for(const q of [edge-1n,edge+1n,edge+(edge>>2n)+1n]){
            for(const delta of [-1n,0n,1n]){
                const n=q*q+delta;
                const len=n.toString(2).length;
                for(const e of [-2,0,2])append(n,e,len);
                append(n,-1074,len+7);
                append(n,1024,len+7);
            }
        }
    }
    return rows;
}

function generateDyadicBoundaryOracle(){
    // The expected coefficients are obtained by exact quotient/remainder
    // and integer root arithmetic, independent of PHP native casts,
    // native-width dispatch and approximate root estimates.
    const hex=n=>n.toString(16).padStart(16,'0');
    const raw=(n,e)=>[n<0n?-1:n>0n?1:0,(n<0n?-n:n).toString(2),n===0n?0:e];
    const canonical=(n,e)=>{
        if(n===0n)return [0,'0',0];
        const bits=n.toString(2), trimmed=bits.replace(/0+$/,'');
        return [1,trimmed,e+bits.length-trimmed.length];
    };
    const gridBits=(q,scale,negative=false)=>{
        const sign=negative?1n<<63n:0n;
        if(!q)return hex(sign);
        const length=q.toString(2).length;
        const top=length-1+scale;
        if(top>1023)return hex(sign|0x7ff0000000000000n);
        if(top< -1022){
            const shift=scale+1074;
            if(shift<0)throw Error('non-grid value');
            return hex(sign|(q<<BigInt(shift)));
        }
        const significand=length>53?q>>BigInt(length-53):q<<BigInt(53-length);
        return hex(sign|(BigInt(top+1023)<<52n)|(significand-(1n<<52n)));
    };
    const roundIntegerRatio=(n,d)=>{
        let q=n/d;
        const twice=2n*(n%d);
        if(twice>d||(twice===d&&(q&1n)))++q;
        return q;
    };
    const rootFloor=n=>{
        let low=0n,high=1n<<BigInt(Math.ceil(n.toString(2).length/2));
        if(high*high<=n)high*=2n;
        while(high-low>1n){
            const mid=(low+high)/2n;
            if(mid*mid<=n)low=mid;else high=mid;
        }
        return low;
    };
    const ratio=[],rootBound=[],root=[];
    const seen=new Set();
    function appendRatio(n,d,e,q,s,negative,label){
        const a=raw(negative?-n:n,e),b=raw(d,0);
        const key=JSON.stringify([a,b]);
        if(seen.has(key))return;
        seen.add(key);
        ratio.push([a,b,gridBits(q,s,negative),label]);
    }
    // Both aligned operands can cross the signed native limit. Small
    // subnormal quotients permit testing numerator and denominator
    // boundaries independently, rather than only testing big/big inputs.
    for(const width of [32,64]){
        const edge=1n<<BigInt(width-1);
        for(const n of [edge/2n-1n,edge/2n+1n,edge-1n,edge+1n,edge+3n,2n*edge-1n,2n*edge+1n]){
            for(const d of [edge/4n+1n,edge/2n+1n,edge-1n,edge+1n,2n*edge-1n,2n*edge+1n]){
                const q=roundIntegerRatio(n,d);
                for(const negative of [false,true]){
                    appendRatio(n,d,-1074,q,-1074,negative,`native ${width}-bit subnormal boundary`);
                }
            }
        }
    }
    // Exactly half-way normal ratios with an aligned numerator of
    // around 63, 64 or 65 bits and a small non-unit denominator.
    for(const factor of [511n,513n,1023n,1025n,2047n,2049n]){
        for(const q of [(1n<<52n)+1n,(1n<<52n)+2n]){
            for(const delta of [-1n,0n,1n]){
                for(const scale of [-52,971]){
                    const rounded=q+(delta>0n||(delta===0n&&(q&1n))?1n:0n);
                    for(const negative of [false,true]){
                        appendRatio((2n*q+1n)*factor+delta,factor,scale-1,rounded,scale,negative,'normal rational midpoint');
                    }
                }
            }
        }
    }

    // An odd positive binary order requires floor(order/2), not
    // nearest-integer order selection. Check both outward bounds.
    for(const precision of [2,3,7,15,32,53,64,128]){
        const values=[1n,2n,3n];
        if(precision>=3)values.push(5n,7n);
        for(const n of values){
            for(const e of [-3,-1,0,1,3,5]){
                const top=n.toString(2).length-1+e;
                if(top%2===0)continue;
                const scale=Math.floor(top/2)-precision+1;
                const shift=e-2*scale;
                if(shift<0)throw Error('unsupported radicand');
                const radicand=n<<BigInt(shift);
                const q=rootFloor(radicand);
                for(const upward of [false,true]){
                    rootBound.push([raw(n,e),precision,upward,canonical(q+(upward&&q*q!==radicand?1n:0n),scale)]);
                }
            }
        }
    }

    // The exact square/cube of the midpoint separates the result from
    // either neighboring representable root. An estimate one ULP too
    // low must not be accepted as the lower bracketing coefficient.
    for(const [scale,coefficients] of [
        [-1074,[0n,1n,2n,(1n<<52n)-1n]],
        [-52,[(1n<<52n)+1n,(1n<<52n)+2n]],
        [971,[(1n<<53n)-3n,(1n<<53n)-1n]],
    ]){
        for(const q of coefficients){
            for(const degree of [2,3]){
                for(const delta of [-1n,0n,1n]){
                    const factor=3n;
                    const numerator=4n*factor*(2n*q+1n)**BigInt(degree)+delta;
                    const expected=gridBits(q+(delta>0n||(delta===0n&&(q&1n))?1n:0n),scale);
                    const hints=[...new Set([-2n,-1n,0n,1n,2n].map(offset=>gridBits(q+offset<0n?0n:q+offset,scale)))];
                    root.push([raw(numerator,(scale-1)*degree-2),raw(factor,0),degree,hints,expected]);
                }
            }
        }
    }
    return {ratio,rootBound,root,rootEstimate:rootEstimateVectors(),rootSeed:rootSeedVectors()};
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/dyadic-boundary-oracle.json', import.meta.url)), JSON.stringify(generateDyadicBoundaryOracle()) + '\n');
