// Disposable fixture only. Enable SCIM solely for this test and revoke the test token.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const socket='/tmp/gw-evolve-db/mysql.sock';
const sql=q=>execFileSync('mariadb',['--no-defaults','-S',socket,'-BNr','g_session','-e',q],{encoding:'utf8'}).trim();
const name='scimtest'+Date.now();
(async()=>{
    assert.equal(sql("SELECT setting_value FROM settings WHERE setting_key='scim_enabled'"),'0');
    const {id,token}=JSON.parse(execFileSync('php',['-d','pdo_mysql.default_socket='+socket,'-r',
        'require "tests/bootstrap.php"; echo json_encode((new Models\\ScimToken())->createToken("QA",1));']));
    assert.ok(+id>0&&token);
    const api=async(method,path,data,status=200)=>{
        const r=await fetch('http://127.0.0.1:18941/api/scim/v2/'+path,{method,redirect:'error',
            headers:{Authorization:'Bearer '+token,'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify(data)});
        assert.equal(r.status,status,method+' '+path);
        if(status!==204)return r.json();
    };
    try{
        sql("UPDATE settings SET setting_value='1' WHERE setting_key='scim_enabled'");
        await api('GET','ServiceProviderConfig');
        await api('GET','Users');
        const user=await api('POST','Users',{userName:name},201);
        const path='Users/'+Number(user.id);
        assert.equal((await api('GET',path)).userName,name);
        assert.equal((await api('PUT',path,{displayName:'Test'})).displayName,'Test');
        assert.equal((await api('PATCH',path,{Operations:[{op:'replace',path:'displayName',value:'Revised'}]})).displayName,'Revised');
        await api('DELETE',path,undefined,204);
        assert.equal((await api('GET',path)).active,false);
        sql('UPDATE scim_tokens SET is_active=0 WHERE id='+Number(id));
        await api('GET','Users',undefined,401);
        console.log('SCIM CRUD and revocation OK');
    }finally{
        sql("UPDATE settings SET setting_value='0' WHERE setting_key='scim_enabled'; DELETE FROM scim_audit_logs WHERE token_id="+Number(id)+"; DELETE FROM scim_tokens WHERE id="+Number(id)+"; DELETE FROM users WHERE username='"+name+"'");
    }
})();
