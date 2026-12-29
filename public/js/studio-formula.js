// Restricted numeric expressions. References are stable node/database/field keys.
function studioFormula(source,lookup) {
    const fail=()=>{throw Error('Invalid formula: '+source.slice(0,100));};
    if(typeof source!=='string'||source.length>400) fail();
    const tokens=source.match(/\[[0-9]+-\d+-\d+\]|\d+(?:\.\d+)?|[A-Za-z]+|>=|<=|<>|!=|\S/g)||[];
    if(tokens.length>160) fail();
    let pos=0;
    const take=s=>tokens[pos]===s&&++pos;
    const need=s=>take(s)||fail();
    const ops=new Map([['=',1],['!=',1],['<>',1],['>',1],['<',1],['>=',1],['<=',1],['+',2],['-',2],['*',3],['/',3],['%',3],['^',4]]);
    function parse(min=1) {
        let left;
        const token=tokens[pos++];
        if(!token) fail();
        if(token==='('){left=parse();need(')');}
        else if(token==='-'){const a=parse(4);left=()=>-a();}
        else if(token[0]==='[') left=()=>Number(lookup(token.slice(1,-1)));
        else if(/^\d/.test(token)) left=()=>Number(token);
        else {
            need('(');
            const args=[parse()];
            while(take(',')) args.push(parse());
            need(')');
            const fn=token.toUpperCase();
            if(fn==='IF'&&args.length===3) left=()=>args[0]()?args[1]():args[2]();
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
                    const a=args.map(f=>f());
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
                const x=a(),y=b();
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
        return ()=>{const v=run();return Number.isFinite(v)?v:fail();};
    }
    const run=parse();
    if(pos!==tokens.length) fail();
    return run();
}
if(typeof module!=='undefined') module.exports=studioFormula;
