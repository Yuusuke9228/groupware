// All row operations are restricted to the current, authorized report result.
function studioFunctions(fn,args,ctx,fail) {
    if(fn==='GROUPINDEX'&&!args.length)return ()=>ctx.groupIndex||1;
    if(fn==='LEVEL'&&!args.length)return ()=>ctx.level||0;
    const arity={"ACOS":[1,1],"ASIN":[1,1],"ATAN":[1,1],"COS":[1,1],"COSH":[1,1],"EXP":[1,1],"FIX":[1,1],"LOG":[1,1],"LOG10":[1,1],"SIGN":[1,1],"SIN":[1,1],"SINH":[1,1],"SQRT":[1,1],"TAN":[1,1],"TANH":[1,1],"TRUNCATE":[1,1],"TOLOWER":[1,1],"TOUPPER":[1,1],"TRIMSTART":[1,1],"TRIMEND":[1,1],"ISARRAY":[1,1],"ISDATE":[1,1],"ISNOTHING":[1,1],"ISNUMERIC":[1,1],"TOBOOLEAN":[1,1],"TOCHAR":[1,1],"TODATETIME":[1,1],"TOINT16":[1,1],"TOINT32":[1,1],"TOINT64":[1,1],"TOUINT16":[1,1],"TOUINT32":[1,1],"TOUINT64":[1,1],"TODECIMAL":[1,1],"TOBYTE":[1,1],"TODOUBLE":[1,1],"TOSINGLE":[1,1],"TOSTRING":[1,1],"HOUR":[1,1],"MINUTE":[1,1],"SECOND":[1,1],"QUARTER":[1,1],"QUARTERNAME":[1,1],"DATEVALUE":[1,1],"TIMEVALUE":[1,1],"FIRST":[1,1],"LAST":[1,1],"MEDIAN":[1,1],"DISTINCTSUM":[1,1],"STDEV":[1,1],"STDEVP":[1,1],"VAR":[1,1],"VARP":[1,1],"MODE":[1,1],"TOARRAY":[1,1],"ATAN2":[2,2],"BIGMUL":[2,2],"IEEEREMAINDER":[2,2],"POW":[2,2],"CONTAINS":[2,2],"ENDSWITH":[2,2],"STARTSWITH":[2,2],"INSTR":[2,2],"FORMAT":[2,2],"ADDYEARS":[2,2],"ADDMONTHS":[2,2],"ADDDAYS":[2,2],"ADDHOURS":[2,2],"ADDMINUTES":[2,2],"ADDSECONDS":[2,2],"ADDMILLISECONDS":[2,2],"RUNNINGVALUE":[2,2],"DATEPART":[2,2],"COUNTROWS":[0,0],"DATESTRING":[0,0],"TIMEOFDAY":[0,0],"TIMER":[0,0],"TIMESTRING":[0,0],"LOOKUP":[3,4],"LOOKUPSET":[3,4],"JOIN":[1,2],"MONTHNAME":[1,2],"WEEKDAYNAME":[1,3],"INDEXOF":[2,3],"LASTINDEXOF":[2,3],"SUBSTRING":[2,3],"CHOOSE":[2,160],"AGGREGATEIF":[3,3],"TIMESERIAL":[3,3],"PARTITION":[4,4]};
    const stats=['FIRST','LAST','MEDIAN','DISTINCTSUM','STDEV','STDEVP','VAR','VARP','MODE','TOARRAY','RUNNINGVALUE','LOOKUP','LOOKUPSET','AGGREGATEIF'];
    const column=args.length===1&&args[0].key&&['SUM','AVG','COUNT','COUNTDISTINCT','MIN','MAX'].includes(fn);
    if(Object.hasOwn(arity,fn)){
        const [min,max]=arity[fn];
        if(args.length<min||args.length>max)fail();
    }else if(!column&&!(args.length===3&&['DATEADD','DATEDIFF'].includes(fn)))return null;
    const even=n=>Math.abs(n%1)===0.5?Math.round(n/2)*2:Math.round(n);
    const iso=d=>d.toISOString().slice(0,23).replace('T',' ');
    function date(s){
        if(typeof s!=='string'||!/^\d{4}-\d\d-\d\d(?:[ T]\d\d:\d\d(?::\d\d(?:\.\d{3})?)?)?$/.test(s))fail();
        const d=new Date(s.replace(' ','T')+'Z');
        if(!iso(d).startsWith(s.replace('T',' ')))fail();
        return d;
    }
    return ()=>{
        if(fn==='CHOOSE'){
            const index=+args[0]();
            return Number.isInteger(index)&&index>0&&args[index]?args[index]():fail();
        }
        if(fn==='COUNTROWS')return ctx.rows?.length??1;
        if(stats.includes(fn)||column){
            const lookup=fn.startsWith('LOOKUP'),values=[];
            if(lookup&&args[3]&&args[3]()!=='rows')fail();
            const source=lookup?args[0]():null;
            const op=['AGGREGATEIF','RUNNINGVALUE'].includes(fn)?String(args[1]()).toUpperCase():fn;
            const index=ctx.i;
            try{
                for(let j=0;j<ctx.rows.length;j++){
                    if(fn==='RUNNINGVALUE'&&j>(index||0))break;
                    ctx.i=j;
                    if(lookup&&args[1]()!=source||fn==='AGGREGATEIF'&&!args[0]())continue;
                    const value=args[lookup||fn==='AGGREGATEIF'?2:0]();
                    if(Array.isArray(value))fail();
                    values.push(value);
                    if(fn==='LOOKUP')break;
                }
            }finally{ctx.i=index;}
            const n=values.length;
            if(op==='COUNT')return n;
            if(op==='COUNTDISTINCT')return new Set(values.map(String)).size;
            if(op==='TOARRAY'||op==='LOOKUPSET')return values;
            if(!n)return op==='SUM'?0:null;
            if(op==='FIRST'||op==='LOOKUP')return values[0];
            if(op==='LAST')return values[n-1];
            if(op==='MODE'){
                const map=new Map();
                for(const v of values)map.set(String(v),(map.get(String(v))||0)+1);
                const m=Math.max(...map.values());
                return values.find(v=>map.get(String(v))===m);
            }
            const nums=values.map(Number),sum=nums.reduce((a,b)=>a+b,0),mean=sum/n;
            if(op==='SUM')return sum;
            if(op==='AVG')return mean;
            if(op==='MIN')return Math.min(...nums);
            if(op==='MAX')return Math.max(...nums);
            if(op==='DISTINCTSUM')return [...new Set(values.map(String))].reduce((a,b)=>a+Number(b),0);
            if(op==='MEDIAN'){nums.sort((a,b)=>a-b);return (nums[n>>1]+nums[(n-1)>>1])/2;}
            if(!['STDEV','STDEVP','VAR','VARP'].includes(op))fail();
            const d=n-Number(!op.endsWith('P'));
            if(!d)return null;
            const v=nums.reduce((a,b)=>a+(b-mean)**2,0)/d;
            return op.startsWith('ST')?Math.sqrt(v):v;
        }
        const a=args.map(f=>f()),[x,y,z,w]=a;
        if(fn==='ISARRAY')return +Array.isArray(x);
        if(fn==='JOIN')return Array.isArray(x)&&String(y??' ').length*x.length<=4096?x.join(y??' '):fail();
        if(fn==='INDEXOF'&&Array.isArray(x))return x.indexOf(y);
        if(a.some(Array.isArray))fail();
        const s=String(x??''),t=String(y??''),chars=Array.from(s);
        const numeric=/^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(s.trim());
        if(['ACOS','ASIN','ATAN','COS','COSH','EXP','LOG','LOG10','SIN','SINH','SQRT','TAN','TANH'].includes(fn))return numeric?Math[fn.toLowerCase()](x):fail();
        const cast=fn.match(/^TO(U?INT(16|32|64)|BYTE|SINGLE|DOUBLE|DECIMAL)$/);
        if(cast){
            if(!numeric)fail();
            if(['SINGLE','DOUBLE','DECIMAL'].includes(cast[1]))return Number(x);
            const u=fn[2]==='U'||fn==='TOBYTE',limit=2**Math.min(53,(cast[2]||8)-Number(!u)),v=even(+x);
            return Number.isSafeInteger(v)&&v>=(u?0:-limit)&&v<limit?v:fail();
        }
        const now=new Date(Date.now()+32400000);
        switch(fn){
            case 'POW':return x**y;
            case 'BIGMUL':return x*y;
            case 'ATAN2':return Math.atan2(x,y);
            case 'SIGN':return Math.sign(x);
            case 'FIX':case 'TRUNCATE':return Math.trunc(x);
            case 'IEEEREMAINDER':return x-even(x/y)*y;
            case 'CONTAINS':return +s.includes(t);
            case 'STARTSWITH':return +s.startsWith(t);
            case 'ENDSWITH':return +s.endsWith(t);
            case 'TOLOWER':return s.toLowerCase();
            case 'TOUPPER':return s.toUpperCase();
            case 'TRIMSTART':return s.trimStart();
            case 'TRIMEND':return s.trimEnd();
            case 'SUBSTRING':return chars.slice(+y,z==null?undefined:+y+Number(z)).join('');
            case 'INDEXOF':case 'INSTR':case 'LASTINDEXOF':{
                const pos=fn==='LASTINDEXOF'?chars.slice(0,z==null?undefined:+z+1).join('').lastIndexOf(t):s.indexOf(t,chars.slice(0,z??0).join('').length);
                return (pos<0?-1:Array.from(s.slice(0,pos)).length)+Number(fn==='INSTR');
            }
            case 'TOSTRING':return s;
            case 'TOCHAR':return chars[0]??'';
            case 'TOBOOLEAN':return /^true$/i.test(s)?1:/^false$/i.test(s)?0:numeric?Number(+x!==0):fail();
            case 'ISNUMERIC':return +numeric;
            case 'ISNOTHING':return +(x==null);
            case 'ISDATE':try{date(x);return 1;}catch{return 0;}
            case 'FORMAT':{
                const m=t.toUpperCase().match(/^([NFCP])([0-8])?$/);
                if(m){
                    const digits=+(m[2]??2);
                    return (m[1]==='C'?'$':'')+(x*(m[1]==='P'?100:1)).toLocaleString('en-US',{useGrouping:m[1]!=='F',minimumFractionDigits:digits,maximumFractionDigits:digits})+(m[1]==='P'?'%':'');
                }
                const d=iso(date(x)),parts={yyyy:d.slice(0,4),MM:d.slice(5,7),dd:d.slice(8,10),HH:d.slice(11,13),mm:d.slice(14,16),ss:d.slice(17,19)};
                return t.replace(/yyyy|MM|dd|HH|mm|ss/g,k=>parts[k]);
            }
            case 'PARTITION':{
                if(w<1||y<0||z<=y)fail();
                const lo=+y+Math.floor((x-y)/w)*w,width=String(+z+1).length;
                return String(x<y?'':Math.min(lo,+z+1)).padStart(width)+':'+String(x>z?'':x<y?y-1:Math.min(z,lo+Number(w)-1)).padStart(width);
            }
            case 'MONTHNAME':return x>=1&&x<=12?new Date(Date.UTC(2020,x-1,1)).toLocaleString('en-US',{month:y?'short':'long',timeZone:'UTC'}):fail();
            case 'WEEKDAYNAME':return new Date((+x+Number(z??1)+1)*86400000).toLocaleString('en-US',{weekday:y?'short':'long',timeZone:'UTC'});
            case 'TIMESERIAL':return iso(new Date((x*3600+y*60+Number(z))*1000)).slice(11,19);
            case 'TIMEVALUE':return iso(date(s.includes('-')?s:'2000-01-01 '+s)).slice(11,19);
            case 'TIMEOFDAY':case 'TIMESTRING':return iso(now).slice(11,19);
            case 'DATESTRING':return iso(now).slice(0,10);
            case 'TIMER':return Math.floor(now/1000)%86400;
        }
        const input=fn==='DATEADD'?z:fn==='DATEPART'||fn==='DATEDIFF'?y:x,d=date(input);
        const unit=({ADDYEARS:'yyyy',ADDMONTHS:'m',ADDDAYS:'d',ADDHOURS:'h',ADDMINUTES:'n',ADDSECONDS:'s',ADDMILLISECONDS:'ms'})[fn]||s.toLowerCase();
        const year=d.getUTCFullYear(),month=d.getUTCMonth()+1,day=d.getUTCDate(),q=Math.ceil(month/3);
        const parts={yyyy:year,m:month,d:day,q,h:d.getUTCHours(),n:d.getUTCMinutes(),s:d.getUTCSeconds(),ms:d.getUTCMilliseconds(),w:d.getUTCDay()+1,y:1+Math.floor((d-Date.UTC(year,0,1))/86400000)};
        if(fn==='DATEPART'){
            if(unit==='ww'){
                const thu=new Date(Date.UTC(year,month-1,day+4-(d.getUTCDay()||7)));
                return Math.ceil(((thu-Date.UTC(thu.getUTCFullYear(),0,1))/86400000+1)/7);
            }
            return parts[unit]??fail();
        }
        if(fn==='QUARTER')return q;
        if(fn==='QUARTERNAME')return 'Q'+q;
        if(fn==='HOUR')return parts.h;
        if(fn==='MINUTE')return parts.n;
        if(fn==='SECOND')return parts.s;
        if(fn==='DATEVALUE')return iso(d).slice(0,10);
        if(fn==='TODATETIME')return iso(d).slice(0,19);
        const months=({yyyy:12,q:3,m:1})[unit],ms=({ww:604800000,w:86400000,y:86400000,d:86400000,h:3600000,n:60000,s:1000,ms:1})[unit];
        if(!months&&!ms)fail();
        if(fn==='DATEDIFF'){
            const end=date(z),idx=v=>Math.floor((v.getUTCFullYear()*12+v.getUTCMonth())/months);
            return months?idx(end)-idx(d):Math.trunc((end-d)/ms);
        }
        if(Math.abs(y)>100000000)fail();
        if(months){
            d.setUTCMonth(month+Math.trunc(y)*months,0);
            d.setUTCDate(Math.min(day,d.getUTCDate()));
        }else d.setTime(+d+Math.trunc(y)*ms);
        return iso(d).slice(0,unit==='ms'?23:ms<86400000||input.length>10?19:10);
    };
}
if(typeof module!=='undefined')module.exports=studioFunctions;
