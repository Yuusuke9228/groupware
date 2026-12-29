// Local SMTP sink. Never deliver QA reports to a real mailbox.
const net=require('node:net');
const {promisify}=require('node:util');
const exec=promisify(require('node:child_process').execFile);
const assert=require('node:assert/strict');
module.exports=async function generate(){
    let message='';
    const smtp=net.createServer(socket=>{
        socket.setEncoding('utf8');
        socket.write('220 localhost ESMTP\r\n');
        let buffer='',data=false;
        socket.on('data',chunk=>{
            buffer+=chunk;
            while(buffer.includes('\r\n')){
                const pos=buffer.indexOf('\r\n'),line=buffer.slice(0,pos);
                buffer=buffer.slice(pos+2);
                if(data&&line!=='.'){message+=line+'\r\n';continue;}
                if(line==='DATA'){data=true;socket.write('354 go\r\n');}
                else if(line==='QUIT'){socket.end('221 bye\r\n');}
                else{data=false;socket.write('250 OK\r\n');}
            }
        });
    });
    await new Promise(resolve=>smtp.listen(0,'127.0.0.1',resolve));
    try{
        await exec('php',['-d','pdo_mysql.default_socket=/tmp/gw-evolve-db/mysql.sock','scripts/process_studio_reports.php'],{
            timeout:30000,env:{...process.env,GW_MAIL_TRANSPORT:'smtp',GW_MAIL_FROM_EMAIL:'qa@example.invalid',
                GW_SMTP_HOST:'127.0.0.1',GW_SMTP_PORT:String(smtp.address().port),GW_SMTP_SECURE:'none',GW_SMTP_AUTH:'0'}
        });
        assert.match(message,/Content-Type: application\/pdf/i);
        const body=message.split(/Content-Disposition: attachment;[^\r]*\r\n\r\n/i)[1];
        assert.ok(body);
        const bytes=Buffer.from(body.split('\r\n--')[0],'base64');
        assert.equal(bytes.toString('ascii',0,5),'%PDF-');
        return bytes;
    }finally{smtp.close();}
};
