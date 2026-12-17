// Browser-level wiring checks for the administrator service settings forms (run with jsdom installed).
const { JSDOM } = require('jsdom');
const fs = require('fs');
const assert = require('assert');
const dom = new JSDOM('<div id="adminMailSettings"></div><div id="adminAiProviders"></div><div id="adminAssistantSettings"></div><div id="brandedEmailPreview"><form id="brandedEmailPreviewForm"><input name="recipient" type="email"><button id="brandedEmailPreviewRefresh" type="submit">Refresh</button></form><p id="brandedEmailPreviewStatus"></p><iframe id="brandedEmailPreviewFrame" sandbox=""></iframe></div>', {url:'https://example.test/admin', runScripts:'outside-only'});
const w = dom.window, calls = [];
const mail = {settings:{enabled:false,mailer:'smtp',host:'',port:null,scheme:'',username:'',password_set:false,from_address:'',from_name:'',ehlo_domain:''},in_use:'env',mailers:{smtp:'SMTP'},schemes:{'':'Automatic',smtps:'TLS'}};
const ai = {providers:[{provider:'openai',label:'OpenAI',where:'Provider',models:['model'],enabled:false,key_set:false,priority:100}]};
const assistant = {settings:{enabled:true,allow_provider:false,greeting:'Hello',guide_override:'',extra_guide:''},default_guide:'## Router\nSteps',guide:{sections:1},ai:{active:false}};
w.CRUD = {esc:s => String(s == null ? '' : s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),api:() => async (path, options) => { calls.push([path,options]); if (path.indexOf('/email-template/preview') === 0) return {html:'<div data-remitova-email-layout="1">Saved Zuri design</div>'}; if (options) return {result:'sent',answer:'Steps',source:'guide'}; if(path==='/mail-settings')return mail;if(path==='/ai-providers')return ai;if(path==='/assistant')return assistant;throw Error(path); }};
w.eval(fs.readFileSync('public_html/assets/console-settings.js','utf8'));
(async()=>{
  await w.ConsoleSettings.mail(); let f=w.document.querySelector('#mailConfig'); assert(f); f.elements.enabled.checked=true; f.elements.host.value='smtp.example.test'; f.elements.port.value='465'; f.elements.password.value='secret'; f.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true})); await new Promise(r=>setTimeout(r,0)); let post=calls.find(c=>c[0]==='/mail-settings' && c[1]); assert.equal(JSON.parse(post[1].body).password,'secret');
  await w.ConsoleSettings.providers(); f=w.document.querySelector('[data-provider]'); f.elements.api_key.value='key'; f.elements.enabled.checked=true; f.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true})); await new Promise(r=>setTimeout(r,0)); post=calls.find(c=>c[0]==='/ai-providers/openai' && c[1]); assert.equal(JSON.parse(post[1].body).enabled,true);
  await w.ConsoleSettings.assistant(); f=w.document.querySelector('#assistantConfig'); assert.equal(f.elements.guide_override.value,assistant.default_guide); f.elements.extra_guide.value='Notes'; f.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true})); await new Promise(r=>setTimeout(r,0)); post=calls.find(c=>c[0]==='/assistant' && c[1]); assert.equal(JSON.parse(post[1].body).extra_guide,'Notes');
  await w.ConsoleSettings.emailPreview(); const preview=w.document.querySelector('#brandedEmailPreviewFrame'); assert(preview.srcdoc.includes('data-remitova-email-layout="1"') && preview.srcdoc.includes('Saved Zuri design'));
  const previewForm=w.document.querySelector('#brandedEmailPreviewForm'); previewForm.elements.recipient.value='reader@example.test'; previewForm.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true})); await new Promise(r=>setTimeout(r,0)); assert(calls.some(c=>c[0]==='/email-template/preview?recipient=reader%40example.test'));
  // Direct deep link still works if console-ops is stale and never invokes its section loader.
  const fallback = new JSDOM('<div id="adminAiProviders">Loading…</div>', {url:'https://example.test/admin#ai-providers',runScripts:'outside-only'});
  fallback.window.CRUD = w.CRUD;
  fallback.window.eval(fs.readFileSync('public_html/assets/console-settings.js','utf8'));
  await new Promise(r=>setTimeout(r,30));
  assert(fallback.window.document.querySelector('form[data-provider]'), 'deep link must start without console-ops');
  fallback.window.close();
  console.log('console settings forms and deep-link fallback: OK');
})().catch(e=>{console.error(e);process.exitCode=1});
