const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
test('live offer listener is recipient scoped, ignores expired/unrelated changes and stops exposing old sessions',()=>{
 const source=fs.readFileSync('assets/js/firestore-crud.js','utf8');
 const method=source.slice(source.indexOf('    watchSeatOffers(callback) {'),source.indexOf('    async getSeatOffers()'));
 let handler,fail,stopped=false,alerts=0,clauses;
 const auth={currentUser:{uid:'buyer-b'}};
 const service=vm.runInNewContext('({'+method+'})',{auth,uid:()=>auth.currentUser.uid,db:{},collection:(_,name)=>name,where:(...args)=>args,query:(...args)=>{clauses=args;return args;},onSnapshot:(_,next,error)=>{handler=next;fail=error;return ()=>{stopped=true;};},Date,Number});
 const stop=service.watchSeatOffers(()=>alerts++);
 assert.deepEqual(clauses[1],['recipientUid','==','buyer-b']);assert.deepEqual(clauses[2],['read','==',false]);
 const emit=(data,type='added')=>handler({docChanges:()=>[{type,doc:{data:()=>data}}]});
 emit({type:'seat_waitlist',emailExpiresAt:Date.now()/1000+30});assert.equal(alerts,1);
 emit({type:'seat_waitlist',emailExpiresAt:Date.now()/1000-1});
 emit({type:'booking',emailExpiresAt:Date.now()/1000+30});
 emit({type:'seat_waitlist',emailExpiresAt:Date.now()/1000+30},'removed');assert.equal(alerts,1);
 auth.currentUser=null;emit({type:'seat_waitlist',emailExpiresAt:Date.now()/1000+30});assert.equal(alerts,1);
 assert.doesNotThrow(()=>fail(new Error('Offline')));stop();assert.equal(stopped,true);
});
