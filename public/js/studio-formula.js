// Restricted numeric expressions. References are stable node/database/field keys.
function studioFormula(source,lookup,context={}) {
    const fail=()=>{throw Error('Invalid formula: '+source.slice(0,100));};
    if(typeof source!=='string'||source.length>400) fail();
    const tokens=source.match(/"[^"]*"|\[[0-9]+-\d+-\d+\]|\d+(?:\.\d+)?|[A-Za-z][A-Za-z0-9]*|>=|<=|<>|!=|\S/g)||[];
    if(tokens.length>160) fail();
    let pos=0,budget=50000;
    context={...context};
    const extra=typeof module!=='undefined'?require('./studio-functions.js'):studioFunctions;
    const take=s=>tokens[pos]===s&&++pos;
    const need=s=>take(s)||fail();
    const ops=new Map([['=',1],['!=',1],['<>',1],['>',1],['<',1],['>=',1],['<=',1],['+',2],['-',2],['*',3],['/',3],['%',3],['^',4]]);
    function parse(min=1) {
        let left;
        const begin=pos,token=tokens[pos++];
        if(!token) fail();
        if(token==='('){left=parse();need(')');}
        else if(token==='-'){const a=parse(4);left=()=>-a();}
        else if(token[0]==='[')left=()=>context.read&&context.rows&&context.i!=null?context.read(context.rows[context.i],token.slice(1,-1)):lookup(token.slice(1,-1));
        else if(token.startsWith('"')&&token.length>1)left=()=>token.slice(1,-1);
        else if(/^\d/.test(token)) left=()=>Number(token);
        else {
            need('(');
            const args=tokens[pos]===')'?[]:[parse()];
            while(take(',')) args.push(parse());
            need(')');
            let fn=token.toUpperCase();
            if(fn==='IIF')fn='IF';
            if(fn==='DATESERIAL')fn='DATE';
            if(fn==='REPLACE'&&args.length===3)fn='SUBSTITUTE';
            const ext=extra(fn,args,context,fail);
            if(ext)left=ext;
            else
            if(!args.length&&['TODAY','NOW','PAGE','TOTALPAGES','ROWNUMBER','GROUPCOUNT'].includes(fn)){
                left=()=>{
                    const today=new Date(Date.now()+32400000).toISOString().replace('T',' ');
                    return {TODAY:today.slice(0,10),NOW:today.slice(0,19),PAGE:context.page||1,TOTALPAGES:context.pages||1,ROWNUMBER:(context.i||0)+1,GROUPCOUNT:context.rows?.length||1}[fn];
                };
            }else if(!args.length)fail();
            else if(['GROUPSUM','PAGESUM','RUNNINGSUM','PREVIOUS','NEXT','SUMIF','COUNTIF'].includes(fn)){
                if(!args[0].key)fail();
                left=()=>{
                    const {rows,i=0,cap=2000,page=1,read}=context;
                    const key=args[0].key;
                    if(fn==='PREVIOUS'||fn==='NEXT'){
                        const a=rows[i+(fn==='NEXT'?1:-1)];
                        return a?read(a,key):null;
                    }
                    let list=fn==='PAGESUM'?rows.slice((page-1)*cap,page*cap):fn==='RUNNINGSUM'?rows.slice(0,i+1):rows;
                    if(fn==='SUMIF'||fn==='COUNTIF'){
                        const v=args[1]();
                        list=list.filter(a=>read(a,key)==v);
                        if(fn==='COUNTIF')return list.length;
                    }
                    return list.reduce((s,a)=>s+Number(read(a,args[2]?.key||key)),0);
                };
            }else if(['SWITCH','COALESCE','ISNULL','CONCAT','LEFT','RIGHT','MID','LEN','REPLACE','TRIM','UPPER','LOWER','SUBSTITUTE','YEAR','MONTH','DAY','DATE','DATEDIFF','DATEADD','EOMONTH','WEEKDAY'].includes(fn)){
                left=()=>{
                    if(fn==='COALESCE'){for(const f of args){const v=f();if(v!=null&&v!=='')return v;}return null;}
                    if(fn==='SWITCH'){
                        const v=args[0]();
                        for(let j=1;j<args.length;j+=2)if(j===args.length-1||args[j]()==v)return args[j+1]?args[j+1]():args[j]();
                        fail();
                    }
                    const a=args.map(f=>f()),[x,y,z]=a,str=String(x??''),chars=Array.from(str);
                    if(fn==='ISNULL')return +(x==null);
                    if(fn==='CONCAT')return a.join('');
                    if(fn==='LEFT')return chars.slice(0,Math.max(0,y)).join('');
                    if(fn==='RIGHT')return y>0?chars.slice(-y).join(''):'';
                    if(fn==='MID')return chars.slice(Math.max(0,y-1),Math.max(0,y-1)+Math.max(0,z)).join('');
                    if(fn==='LEN')return chars.length;
                    if(fn==='TRIM')return str.trim();
                    if(fn==='LOWER')return str.toLowerCase();
                    if(fn==='UPPER')return str.toUpperCase();
                    if(fn==='REPLACE'){chars.splice(Math.max(0,y-1),z,a[3]);return chars.join('');}
                    if(fn==='SUBSTITUTE'){if(str.length*String(z).length>100000)fail();return y===''?str:str.split(y).join(z);}
                    const iso=d=>d.toISOString().slice(0,10);
                    const date=fn==='DATE'?new Date(Date.UTC(x,y-1,z)):new Date(str.slice(0,10)+'T00:00:00Z');
                    if(fn==='DATE'){
                        if(date.getUTCFullYear()!=x||date.getUTCMonth()+1!=y||date.getUTCDate()!=z)fail();
                        return iso(date);
                    }
                    if(iso(date)!==str.slice(0,10))fail();
                    if(fn==='YEAR')return date.getUTCFullYear();
                    if(fn==='MONTH')return date.getUTCMonth()+1;
                    if(fn==='DAY')return date.getUTCDate();
                    if(fn==='WEEKDAY')return date.getUTCDay()+1;
                    if(fn==='DATEDIFF')return (Date.parse(String(y).slice(0,10))-date)/86400000;
                    if(fn==='DATEADD')date.setUTCDate(date.getUTCDate()+Number(y));
                    if(fn==='EOMONTH')date.setUTCMonth(date.getUTCMonth()+Number(y||0)+1,0);
                    return iso(date);
                };
            }else if(fn==='IF'&&args.length===3) left=()=>args[0]()?args[1]():args[2]();
            else if(fn==='IFS'&&args.length%2===0) left=()=>{
                for(let i=0;i<args.length;i+=2)if(args[i]())return args[i+1]();
                return fail();
            };
            else if(fn==='AND'||fn==='OR')left=()=>+(fn==='AND'?args.every(f=>f()):args.some(f=>f()));
            else if(fn==='NOT'&&args.length===1)left=()=>+!args[0]();
            else if(['MOD','POWER'].includes(fn)&&args.length===2)left=()=>fn==='MOD'?args[0]()%args[1]():args[0]()**args[1]();
            else if(['SUM','AVG','MIN','MAX','COUNT','COUNTDISTINCT','ROUND','ROUNDUP','ROUNDDOWN','ABS','CEIL','CEILING','FLOOR'].includes(fn)) {
                if(fn.startsWith('ROUND')&&args.length>2||['ABS','CEIL','CEILING','FLOOR'].includes(fn)&&args.length!==1) fail();
                left=()=>{
                    const a=args.map(f=>Number(f()));
                    if(fn==='COUNT')return a.length;
                    if(fn==='COUNTDISTINCT')return new Set(a).size;
                    if(fn==='CEILING')return Math.ceil(a[0]);
                    if(fn.startsWith('ROUND')) {
                        const d=a[1]??0;
                        if(!Number.isInteger(d)||Math.abs(d)>8) fail();
                        const shift=(x,n)=>{
                            const [base,exponent=0]=String(x).split('e');
                            return Number(base+'e'+(+exponent+n));
                        };
                        const round=fn==='ROUNDUP'?Math.ceil:fn==='ROUNDDOWN'?Math.floor:Math.round;
                        return Math.sign(a[0])*shift(round(shift(Math.abs(a[0]),d)),-d);
                    }
                    if(fn==='SUM'||fn==='AVG') return a.reduce((s,n)=>s+n,0)/(fn==='AVG'?a.length:1);
                    return Math[fn.toLowerCase()](...a);
                };
            } else fail();
        }
        while((ops.get(tokens[pos])||0)>=min) {
            const op=tokens[pos++], a=left,b=parse(ops.get(op)+(op==='^'?0:1));
            left=()=>{
                const av=a(),bv=b();
                if(['=','!=','<>','>','<','>=','<='].includes(op))return +({'=':av==bv,'!=':av!=bv,'<>':av!=bv,'>':av>bv,'<':av<bv,'>=':av>=bv,'<=':av<=bv}[op]);
                const x=Number(av),y=Number(bv);
                if(!Number.isFinite(x)||!Number.isFinite(y)) fail();
                switch(op) {
                    case '+':return x+y; case '-':return x-y; case '*':return x*y;
                    case '/':return y?x/y:fail(); case '%':return y?x%y:fail(); case '^':return x**y;
                    case '=':return +(x===y); case '>':return +(x>y); case '<':return +(x<y);
                    case '>=':return +(x>=y); case '<=':return +(x<=y); default:return +(x!==y);
                }
            };
        }
        const run=left;
        const result=()=>{if(--budget<0)fail();const v=run();return Array.isArray(v)||v===null||Number.isFinite(v)||(typeof v==='string'&&v.length<=4096)?v:fail();};
        if(pos===begin+1&&token.startsWith('['))result.key=token.slice(1,-1);
        return result;
    }
    const run=parse();
    if(pos!==tokens.length) fail();
    const result=run();return Array.isArray(result)?fail():result;
}
if(typeof module!=='undefined') module.exports=studioFormula;
