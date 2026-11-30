#!/usr/bin/env node
// Independently construct exact decimal values, spellings and native-range expectations.
import {writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

function generateDecimalRepresentationOracle(){
    let state=0xf792a341;
    const next=()=>{state^=state<<13;state^=state>>>17;state^=state<<5;return state>>>0;};
    const signed=n=>[n<0n?-1:n>0n?1:0,String(n<0n?-n:n)];
    function text(c,s,negative,options){
        const {fraction=0,zeros=0,leading=0,bare=false,omit=false,exponentPadding=0,upper=false,whitespace=false,plus=false}=options;
        const raw=String(c)+"0".repeat(zeros);
        let digits=raw.padStart(fraction+1,"0");
        let integer=fraction?digits.slice(0,-fraction):digits;
        let tail=fraction?digits.slice(-fraction):"";
        integer="0".repeat(leading)+integer;
        if(bare&&fraction&&/^0+$/.test(integer))integer="";
        const exp=s-BigInt(zeros)+BigInt(fraction);
        if(omit&&exp!==0n)throw Error("cannot omit a nonzero exponent");
        const sign=negative?"-":plus?"+":"";
        const expSign=exp<0n?"-":plus?"+":"";
        const magnitude=String(exp<0n?-exp:exp).padStart(exponentPadding+1,"0");
        const spelling=sign+integer+(fraction?"."+tail:"")+(omit?"":(upper?"E":"e")+expSign+magnitude);
        return whitespace?" \t"+spelling+"\r\n":spelling;
    }
    const rows=[];
    function append(c,s,negative,options){
        const input=text(c,s,negative,options);
        const equivalent=text(c,s,negative,{fraction:7,zeros:3,leading:2,bare:true,plus:true,upper:true,exponentPadding:5});
        const sign=c===0n?0:negative?-1:1;
        const coeff=String(c).replace(/0+$/,"")||"0";
        const canonicalScale=sign===0?0n:s+BigInt(String(c).length-coeff.length);
        const order=sign===0?0n:canonicalScale+BigInt(coeff.length);
        const scales={};
        const maxLength=sign===0?1:String(c).length+(options.zeros??0);
        for(let length=coeff.length;length<=maxLength;length++){
            scales[length]=sign===0?[0,"0"]:signed(order-BigInt(length));
        }
        const parity=sign===0||canonicalScale>0n?0:canonicalScale<0n?null:Number(BigInt(coeff)%2n);
        const integer={};
        for(const width of [32,64]){
            const min=-(1n<<BigInt(width-1)),max=-min-1n;
            if(parity===null)integer[width]=["invalid",null];
            else if(sign===0)integer[width]=["value","0"];
            else if(canonicalScale>19n)integer[width]=["overflow",null];
            else{
                const n=BigInt(sign)*BigInt(coeff)*10n**canonicalScale;
                integer[width]=n<min||n>max?["overflow",null]:["value",String(n)];
            }
        }
        // A second independently constructed value gives a known order,
        // even when the exponent cannot be converted to any native integer.
        const nextValue=text(c+1n,s,negative,{fraction:2,zeros:2,leading:1,exponentPadding:2,upper:true});
        const orderToNext=negative?1:-1;
        rows.push({input,equivalent,nextValue,orderToNext,sign,coefficient:coeff,order:signed(order),scales,parity,integer,
            plain:options.omit===true&&(options.fraction??0)===0});
    }
    const boundaries=[0n,1n,2n,3n,7n,9n,10n,11n,99n,100n,101n,2147483647n,2147483648n,2147483649n,9007199254740991n,9007199254740992n,9007199254740993n,9223372036854775807n,9223372036854775808n,9223372036854775809n];
    for(const c of boundaries){
        for(const negative of [false,true]){
            append(c,0n,negative,{leading:80,omit:true,plus:true,whitespace:true});
            append(c,0n,negative,{fraction:5,zeros:5,leading:2,omit:true,whitespace:true});
            append(c,-1n,negative,{fraction:7,zeros:2,leading:2,plus:true,upper:true,exponentPadding:3,bare:true});
        }
    }
    for(const scale of [-1000n,-324n,-323n,-20n,-19n,-18n,-10n,-9n,-8n,-2n,-1n,0n,1n,2n,8n,9n,10n,18n,19n,20n,308n,309n,1000n]){
        const c=scale%2n===0n?1234500n:12345n;
        append(c,scale,false,{fraction:4,zeros:3,leading:3,exponentPadding:4,plus:true});
        append(c,scale,true,{fraction:12,zeros:0,leading:2,bare:true,whitespace:true});
    }
    // Carry/borrow boundaries for arbitrary-length signed decimal scales.
    for(const digits of [18,19,20,100,256]){
        const center=10n**BigInt(digits);
        for(const offset of [-9n,-1n,0n,1n,9n]){
            for(const sign of [-1n,1n]){
                append(1234500n,sign*(center+offset),false,{fraction:9,zeros:4,leading:2,exponentPadding:2,upper:true});
                append(0n,sign*(center+offset),true,{fraction:9,zeros:3,leading:4,bare:true});
            }
        }
    }
    for(let i=0;i<48;i++){
        let c=BigInt(next())*10n**BigInt(next()%7)+BigInt(next()%1000);
        if(i%4===0)c*=10n**BigInt(next()%9);
        const s=BigInt(next()%51-25);
        append(c,s,i%2===0,{fraction:next()%18,zeros:next()%7,leading:next()%8,bare:i%3===0,
            plus:i%2===0,upper:i%3===0,exponentPadding:next()%5,whitespace:i%5===0});
    }
    // The integer lexical path must handle many leading zeros without
    // classifying the raw token length as native arithmetic overflow.
    for(const c of [0n,1n,2147483647n,2147483648n,9223372036854775807n,9223372036854775808n]){
        for(const negative of [false,true])append(c,0n,negative,{leading:2048,omit:true,plus:true,whitespace:true});
    }
    return rows;
}

writeFileSync(fileURLToPath(new URL('../tests/Fixtures/decimal-representation-oracle.json', import.meta.url)), JSON.stringify(generateDecimalRepresentationOracle()) + '\n');
