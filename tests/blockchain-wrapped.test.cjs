const {test}=require('node:test'),assert=require('node:assert/strict');
const {createBlockchainService}=require('../functions/blockchain');
const H=require('./blockchain-test-helpers.cjs');
async function fixture(){const db=H.database(H.records()),p=H.provider(),s=createBlockchainService(db,{projectId:'test-project',rpc:p.rpc,fail:H.fail,signer:H.signer});const op=await s.prepare('alice',{recordId:'mint'}),f=H.receipt(op);f.tx.to='0x'+'7'.repeat(40);f.receipt.to=f.tx.to;f.tx.input='0xcef6d209'+'0'.repeat(64)+op.calldata.slice(2)+'0'.repeat(32);return {db,p,s,op,f};}
test('wrapped authorized operation confirms only with the exact ticket-contract receipt event',async()=>{
 const {db,p,s,f}=await fixture();p.set(f);const result=await s.verify('alice',{recordId:'mint',transactionHash:H.hash});assert.equal(result.status,'CONFIRMED');assert.equal(db.records['NFTTickets/ticket'].transactionHash,H.hash);
});
test('wrappers cannot confirm with unrelated calldata, missing authorization, wrong actor, forged logs or unconfirmed execution',async()=>{
 for(const change of [
  f=>{f.f.tx.input='0xcef6d209';},f=>{f.f.tx.from=H.bob;},f=>{f.f.receipt.from=H.bob;},
  f=>{f.f.receipt.logs=[];},f=>{f.f.receipt.logs[0].address=f.f.tx.to;},
  f=>{f.f.receipt.logs[0].topics[1]='0x'+'9'.repeat(64);},f=>{f.f.receipt.logs[0].removed=true;},
  f=>{f.f.receipt.status='0x0';},f=>{f.f.receipt=null;},f=>{f.f.tx.value='0x1';},
  f=>{f.f.block.hash='0x'+'0'.repeat(64);},
  f=>{delete f.db.records['BlockchainAuthorizations/'+H.policy.hash(f.op.calldata).slice(2)];}
 ]){const f=await fixture();change(f);f.p.set(f.f);const before=structuredClone(f.db.records);await assert.rejects(f.s.verify('alice',{recordId:'mint',transactionHash:H.hash}));assert.deepEqual(f.db.records,before);}
});
