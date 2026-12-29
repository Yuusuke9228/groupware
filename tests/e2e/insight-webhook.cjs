// Isolated demo fixture only. Nothing leaves loopback.
const fs = require('node:fs'), https = require('node:https'), crypto = require('node:crypto');
const {promisify} = require('node:util');
const exec = promisify(require('node:child_process').execFile);
const assert = require('node:assert/strict');
const secret = crypto.randomBytes(32).toString('hex');
const dir = '/tmp/gw-evolve-db/hook-test/';
const requests=[];
const server = https.createServer({key:fs.readFileSync(dir+'key.pem'),cert:fs.readFileSync(dir+'test.pem')},(req,res)=>{
    let payload='';
    req.on('data',chunk=>payload+=chunk);
    req.on('end',()=>{
        requests.push({body:JSON.parse(payload),signed:req.headers['x-teamspace-signature']===
            crypto.createHmac('sha256',secret).update(payload).digest('hex')});
        res.writeHead(204);res.end();
    });
});
(async()=>{
    await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    try {
        await exec('php',['-d','pdo_mysql.default_socket=/tmp/gw-evolve-db/menu.sock','-d','curl.cainfo='+dir+'ca.pem','-r',String.raw`
            require "tests/bootstrap.php";
            $db=Core\Database::getInstance();
            if($db->fetch("SELECT DATABASE() n")["n"]!=="ts_nav_test") exit(2);
            $db->beginTransaction();
            try {
                $db->execute("UPDATE teamspace_insights SET next_run=NULL");
                foreach ([20000,30000] as $min) {
                    $cfg=["source"=>3,"metric"=>5,"threshold"=>$min,"yes"=>"webhook","no"=>"skip","interval"=>60];
                    $db->execute("INSERT INTO teamspace_insights(owner_id,name,definition,next_run) VALUES(1,?,?,NOW())",["QA",json_encode($cfg)]);
                }
                if(Services\InsightWorker::process($db)) throw new RuntimeException();
            } finally { $db->rollBack(); }
        `],{env:{...process.env,TEAMSPACE_INSIGHT_WEBHOOK:'https://127.0.0.1:'+server.address().port,
            TEAMSPACE_INSIGHT_SECRET:secret,SSL_CERT_FILE:dir+'ca.pem',NO_PROXY:'127.0.0.1'}});
        assert.equal(requests.length,1);
        assert(requests[0].signed);
        assert.equal(+requests[0].body.totals.amount,20000);
        assert.deepEqual(Object.keys(requests[0].body).sort(),['scheduled_at','totals','view_id']);
        console.log('Signed TLS webhook, restricted payload and skipped branch OK');
    } finally { server.close(); }
})().catch(e=>{console.error(e.stderr||e.message);process.exitCode=1});
