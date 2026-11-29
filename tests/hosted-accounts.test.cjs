const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),{execFileSync}=require('node:child_process');
test('Render inactivate and reactivate use authenticated PHP, not callable Functions',async()=>{
 const calls=[],context=vm.createContext({window:{location:{hostname:'ticksecure.onrender.com'},tsFirebase:{backend:{compatible:true,endpoint:'/api/backend.php'}}},auth:{currentUser:{getIdToken:async()=>'test-token'}},fetch:async(url,options)=>{calls.push({url,options});return {ok:true,json:async()=>({data:{status:'inactive'}})}},getFunctions:()=>{throw Error('Wrong backend')},app:{}});
 vm.runInContext(fs.readFileSync('assets/js/backend-client.js','utf8').replace(/import[\s\S]*?from\s+['"][^'"]+['"];?/g,'').replaceAll('export ',''),context);
 for(const action of ['inactivate','reactivate']){
  await context.invokeTrustedBackend({userId:'fixture',action},{name:'manageAdminAccount'});
  assert.equal(calls.at(-1).url,'/api/backend.php');assert.equal(calls.at(-1).options.headers.Authorization,'Bearer test-token');
  assert.equal(JSON.parse(calls.at(-1).options.body).data.action,action);
 }
 context.auth.currentUser=null;
 await assert.rejects(context.invokeTrustedBackend({action:'inactivate'},{name:'manageAdminAccount'}),/signed in/);
 assert.equal(calls.length,2);
});
test('account endpoint stays disabled by default; local opt-in cannot open remote access',()=>{
 const source=fs.readFileSync('api/backend.php','utf8');
 const definitions=['backend_is_loopback_request','backend_accounts_is_enabled'].map(name=>source.match(new RegExp('function '+name+'\\(\\): bool\\s*\\{[\\s\\S]*?\\n\\}'))[0]).join('\n');
 const php=process.platform==='win32'?'C:/xampp/php/php.exe':'php';
 for(const [local,hosted,address,expected]of [['','','203.0.113.1',false],['1','','203.0.113.1',false],['1','','127.0.0.1',true],['','1','203.0.113.1',true]]){
  const code=definitions+`; $_SERVER['REMOTE_ADDR']='${address}'; echo backend_accounts_is_enabled()?'yes':'no';`;
  const out=execFileSync(php,['-r',code],{env:{...process.env,TICKSECURE_PHP_ACCOUNTS:local,TICKSECURE_HOSTED_ACCOUNTS:hosted},encoding:'utf8'});
  assert.equal(out,expected?'yes':'no');
 }
 assert.match(fs.readFileSync('Dockerfile','utf8'),/TICKSECURE_HOSTED_ACCOUNTS=1/);
});
