// Exercise the actual reseller assistant loader, submit handler and guide fallback in a browser-like DOM.
const {JSDOM} = require('jsdom');
const fs = require('fs');
const assert = require('assert');
const dom = new JSDOM('<body data-console-section="assistant"><section data-panel-section="assistant"><div id="assistantStatus">Loading…</div><form id="assistantForm" method="post" hidden><input name="question" required minlength="3"><button type="submit" disabled>Ask</button></form><div id="assistantSuggestions"></div><div id="assistantAnswer"></div><div id="assistantSteps"></div></section></body>', {url:'https://example.test/reseller/assistant',runScripts:'outside-only'});
const w=dom.window, requests=[];
w.CRUD = {esc:s=>String(s == null ? '' : s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),table:()=>'',mountAll:()=>{},api:()=>async (path,opts)=>{requests.push([path,opts]);if(path==='/assistant') return {enabled:true,greeting:'Welcome',ai_active:true,provider:'groq',suggestions:['How do I set up my router?']};if(path==='/assistant/ask')return {answer:'Connect the router.',source:'provider',provider:'groq',model:'example',sections:['Router'],explain:''};throw Error(path)}};
w.eval(fs.readFileSync('public_html/assets/console-reseller.js','utf8'));
(async()=>{
  await new Promise(r=>setTimeout(r,20));
  const f=w.document.querySelector('#assistantForm');
  assert.equal(f.hidden,false); assert.equal(f.querySelector('button').disabled,false);
  assert(w.document.querySelector('#assistantStatus').textContent.includes('AI assistance active'));
  assert(!w.document.querySelector('#assistantStatus').textContent.toLowerCase().includes('groq'),'the active provider stays internal');
  f.elements.question.value='How do I set up my router?';
  const e=new w.Event('submit',{bubbles:true,cancelable:true});
  assert.equal(f.dispatchEvent(e),false,'submit must be intercepted instead of refreshing the page');
  await new Promise(r=>setTimeout(r,10));
  assert.equal(requests.filter(([p])=>p==='/assistant/ask').length,1);
  assert(w.document.querySelector('#assistantAnswer').textContent.includes('Connect the router.'));
  assert(w.document.querySelector('#assistantAnswer').textContent.includes('Answered with AI assistance'));
  assert(!w.document.querySelector('#assistantAnswer').textContent.toLowerCase().includes('groq'),'the answer does not disclose the provider');
  dom.window.close(); console.log('reseller assistant form: OK');
})().catch(e=>{console.error(e);process.exitCode=1});
