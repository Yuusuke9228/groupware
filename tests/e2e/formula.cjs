const assert=require('node:assert/strict'),calc=require('../../public/js/studio-formula.js');
assert.equal(calc('IF([0-1-2]>5,ROUND([0-1-2]*12.5*1.1,0),0)',()=>10),138);
assert.equal(calc('MAX(3, SUM(4,2^3)) + ABS(-1) - AVG(1,3)'),11);
assert.equal(calc('IF(0,1/0,ROUND(-4.5))'),-5);
for(const expr of ['1/0','3 +', 'alert(1)','constructor(1)','2^99999','1 2','[1-2-3]','Math.random()','1;2']) assert.throws(()=>calc(expr,()=>NaN));
assert.equal(calc('ROUND(1.005,2)'),1.01);
assert.equal(calc('ROUNDUP(-1.001,2)'),-1.01);
assert.equal(calc('ROUNDDOWN(1.999,2)'),1.99);
assert.equal(calc('IFS(0,1/0,AND(NOT(0),OR(1,0)),POWER(2,3))'),8);
assert.equal(calc('COUNTDISTINCT(1,1,2)+MOD(10,3)+CEILING(1.1)'),5);
assert.throws(()=>calc('MOD(2,0)'));
const rows=[1,2,3].map(i=>({'0-1-1':i*10,'0-1-2':i%2,'0-1-4':null}));
for(const [expr,expected] of require('./expressions.json')){
    assert.equal(calc(expr,k=>rows[1][k],{rows,i:1,page:1,pages:2,cap:2,read:(a,k)=>a[k]}),expected,expr);
}
