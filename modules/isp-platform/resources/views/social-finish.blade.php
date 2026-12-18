<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Signing you in · {{ \App\Support\CustomDomain::brandForView()['name'] }}</title><link rel="stylesheet" href="/isp/assets/site.css"><style>body{min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#071b57,#0754e8)}.box{width:min(420px,calc(100% - 28px));padding:28px;background:white;border-radius:20px}.box p{color:#63728f;line-height:1.5}.msg{color:#a12d3d;min-height:22px}.box a{color:#0754e8;font-weight:700}</style></head><body><main class="box"><a class="brand" href="/isp/">◉ <b>{{ \App\Support\CustomDomain::brandForView()['name'] }}</b></a><h1>Signing you in…</h1><p id="msg" class="msg" role="status" aria-live="polite">Completing your sign-in. This only takes a moment.</p><p><a href="/isp/login">Back to sign in</a></p><noscript><p class="msg">JavaScript is switched off in this browser, so the sign-in cannot be completed. Turn it on and sign in again.</p></noscript></main>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
// The provider's callback sent the browser here with a single-use ticket. The ticket is exchanged for the session
// token over POST, so the token itself never appears in an address bar, a history entry or a server log.
(function(){
  const msg=document.querySelector('#msg');
  const ticket=new URLSearchParams(location.search).get('ticket')||'';
  // Take the ticket out of the address bar straight away: it must not be copied, shared or left in history.
  try{ if(ticket){ history.replaceState(null,'',location.pathname); } }catch(e){}
  const store={get(k){try{return sessionStorage.getItem(k)}catch(e){return null}},set(k,v){try{sessionStorage.setItem(k,v);return true}catch(e){return false}},remove(k){try{sessionStorage.removeItem(k)}catch(e){}}};
  if(!ticket){ msg.textContent='This sign-in link is incomplete. Please sign in again.'; return; }
  (async function(){
    try{
      const r=await fetch('/isp/api/auth/social/finish',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({ticket})});
      const text=await r.text(); let j=null; try{ j=JSON.parse(text); }catch(e){}
      if(!j){ throw new Error('The server answered in a way this page cannot read ('+r.status+'). Please try again in a moment.'); }
      // A second factor is never skipped: continue on the two-factor page.
      if(j.mfa_required){ store.set('mfa_challenge',j.challenge); location.replace('/isp/mfa'); return; }
      if(!r.ok||!j.token){ throw new Error(j.message||'This sign-in could not be completed. Please sign in again.'); }
      if(!store.set('netbill_token',j.token)){ msg.textContent='Signed in, but this browser is blocking site data, so the session cannot be kept. Allow site data for this site, then sign in again.'; return; }
      store.remove('mfa_challenge');
      location.replace(j.redirect||'/isp/dashboard');
    }catch(e){ msg.textContent=(e&&e.message)||'This sign-in could not be completed. Please sign in again.'; }
  })();
})();
</script></body></html>
