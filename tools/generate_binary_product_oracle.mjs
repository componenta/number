#!/usr/bin/env node
// Independent exact unsigned binary multiplication oracle.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateBinaryProductOracle(){
    // BigInt is independent of PHP native-width dispatch and limb arithmetic.
    const rows=[],seen=new Set();
    function append(a,b){
        if(a<b)[a,b]=[b,a];
        const left=a.toString(2),right=b.toString(2);
        const key=left+':'+right;
        if(seen.has(key))return;
        seen.add(key);
        rows.push([left,right,(a*b).toString(2)]);
    }
    // Products on either side of the signed 32/64-bit limits, including
    // products that cannot be represented exactly as binary64.
    for(const width of [32,64]){
        for(const sum of [width-2,width-1,width,width+1,width+2]){
            for(const aBits of [1,2,Math.floor(sum/2),Math.floor(sum/2)+1]){
                const bBits=sum-aBits;
                const a=(1n<<BigInt(aBits))-1n,b=(1n<<BigInt(bBits))-1n;
                append(a,b);
                append((1n<<BigInt(aBits-1)),(1n<<BigInt(bBits-1)));
                append(a,b>0n?b-1n:0n);
            }
        }
    }
    // Carry propagation across full limbs, sparse operands, and identities.
    for(const width of [14,15,16,29,30,31,32,45,46,61,62,63,64,92,93,94,124,125,128,256,512,1024,2098]){
        const edge=1n<<BigInt(width);
        for(const [a,b] of [
            [edge-1n,edge-1n],[edge-1n,edge+1n],[edge,edge],
            [edge+1n,edge+1n],[edge-1n,0n],[edge-1n,1n],
            [edge*edge-1n,edge-1n],[edge*edge+1n,edge-1n],
            [edge+1n,3n],
        ])append(a,b);
    }
    let seed=0x9ca58142;
    const next=()=>{seed^=seed<<13;seed^=seed>>>17;seed^=seed<<5;return seed>>>0};
    function random(length){let n=1n;for(let i=1;i<length;++i)n=(n<<1n)|BigInt(next()&1);return n}
    for(const length of [15,31,53,64,128,256,512,1024,2098]){
        for(let i=0;i<5;i++)append(random(length),random(1+next()%length));
    }
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/binary-product-oracle.json', import.meta.url)), JSON.stringify(generateBinaryProductOracle()) + '\n');
