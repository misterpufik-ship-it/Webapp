const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
let source = fs.readFileSync(__dirname + '/../public_html/js/app.js', 'utf8').replace(/import[\s\S]*?from [^;]+;/g, '').replace(/init\(\);\s*$/, '');
const elements = new Map();
function element(id) {
  if (!elements.has(id)) elements.set(id, {value:'', textContent:'', innerHTML:'', disabled:false, classList:{add(){},remove(){},toggle(){}}, addEventListener(){},querySelectorAll(){return []},focus(){}});
  return elements.get(id);
}
const ctx = {console, Account:{headers:()=>({}), webInvite:()=>'', telegramInvite:()=>'', refresh:async()=>{}}, document:{getElementById:element}, crypto:require('node:crypto').webcrypto, QUESTIONS:{blockA: Array.from({length:8},(_,i)=>({id:'A'+i,type:'multi'})),blockNick:[{}]}, fetch:async()=>({ok:true,json:async()=>({ok:true,messages:[]})})};
vm.createContext(ctx);vm.runInContext(source,ctx);
assert.equal(vm.runInContext('allSteps().length',ctx),9);
assert.equal(vm.runInContext('isQuestionnaireComplete()',ctx),false);
vm.runInContext(`state.answers.nicknames = {call_partner:'A',partner_calls_me:'B'}; QUESTIONS.blockA.forEach(q => state.answers.blockA[q.id] = {selected:['direct'],custom:''});`,ctx);
assert.equal(vm.runInContext('isQuestionnaireComplete()',ctx),true);
vm.runInContext(`renderMessages([{role:'partner',text:'<script>bad</script>',at:'2026-12-01'}])`,ctx);
assert.ok(element('pair-messages').innerHTML.includes('&lt;script&gt;'));
vm.runInContext(`showResult({clarification_needed:true,clarification_question:'Что важно?'})`,ctx);
assert.equal(element('clarify-question').textContent,'Что важно?');
(async()=>{
 vm.runInContext(`state.pair = {code:'ABCDEF',role:'owner'}; translationSession='preview';`,ctx);
 element('approved-message').value='Мой согласованный текст';
 await vm.runInContext('sendApproved()',ctx);
 assert.equal(vm.runInContext('translationSession',ctx),null);
 assert.equal(element('send-status').textContent,'Сообщение отправлено партнёру.');
 console.log('6 UI workflow checks passed');
})().catch(e=>{console.error(e);process.exitCode=1});
