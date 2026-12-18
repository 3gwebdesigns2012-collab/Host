@php
    $cdBrand = \App\Support\CustomDomain::brandForView();
    // Social sign-in buttons: only on the platform's own sign-in page (the callback URL is registered with each
    // provider for this domain) and only for the providers the administrator has switched on and fully configured.
    $socialHtml = '';
    if ($mode === 'login' && ! $cdBrand['custom']) {
        $socialReturn = trim((string) request()->query('return_to'));
        foreach (app(\App\Services\Auth\SocialLoginService::class)->available() as $sp) {
            $href = $sp['url'].($socialReturn !== '' ? '?return_to='.rawurlencode($socialReturn) : '');
            $socialHtml .= '<a class="social-btn" data-social-provider="'.e($sp['key']).'" href="'.e($href).'">Continue with '.e($sp['label']).'</a>';
        }
        if ($socialHtml !== '') {
            $socialHtml = '<div class="social" id="socialLogin">'.$socialHtml.'<div class="social-sep"><span>or use your email</span></div></div>';
        }
    }
@endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $mode === 'register' ? 'Create account' : ($mode === 'verify' ? 'Verify account' : 'Client login') }} · {{ $cdBrand['name'] }}</title><link rel="stylesheet" href="/isp/assets/site.css"><style>body{min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#071b57,#0754e8)}.auth{width:min(460px,calc(100% - 28px));background:white;border-radius:22px;padding:30px;box-shadow:0 25px 80px #00143f66}.auth h1{font:800 27px Manrope;margin:8px 0}.auth p{color:#63728f;line-height:1.5}.auth label{display:block;margin:14px 0 6px;font-weight:700;font-size:13px}.auth input,.auth select{width:100%;padding:13px;border:1px solid #d9e3f3;border-radius:10px;font:inherit;background:#fff}.auth button{border:0;width:100%;margin-top:20px;padding:14px;border-radius:12px;background:#0754e8;color:white;font-weight:800;font-size:15px;cursor:pointer}.auth button:disabled{opacity:.65;cursor:progress}.auth .brand{margin-bottom:24px}.message{margin-top:14px;color:#b42318;min-height:22px}.social{display:grid;gap:9px;margin:18px 0 4px}.social-btn{display:block;text-align:center;text-decoration:none;margin:0;padding:12px;border:1px solid #d9e3f3;border-radius:12px;background:white;color:#0b1b3f;font-weight:800;font-size:15px}.social-btn:hover{background:#f2f6ff;border-color:#0754e8}.social-sep{display:flex;align-items:center;gap:10px;color:#63728f;font-size:12px;margin:6px 0 2px}.social-sep::before,.social-sep::after{content:"";flex:1;height:1px;background:#e3eaf6}.auth-foot{text-align:center;margin-top:15px;font-size:13px}.auth-foot a{color:#0754e8;font-weight:700}.code{letter-spacing:12px;text-align:center;font-size:24px!important;font-weight:800}.back{color:#0754e8;text-decoration:none;font-size:13px;font-weight:700}</style></head><body><main class="auth"><a class="brand" href="/isp/">◉ <b>{{ $cdBrand['name'] }}@if(!$cdBrand['custom'])<i>ISP</i><small>Fast · Reliable · Affordable</small>@endif</b></a>
<h1>{{ $mode === 'register' ? 'Get connected' : ($mode === 'verify' ? 'Verify your account' : 'Welcome back') }}</h1><p>{{ $mode === 'verify' ? 'Enter the six-digit code sent using your preferred available contact method.' : ($mode === 'register' ? 'Create your reseller account. Start with a 14-day trial.' : 'Sign in to manage your internet account.') }}</p>
{!! $socialHtml !!}
<form id="authForm" method="post" novalidate>
@if($mode === 'register')<label for="name">Full name</label><input id="name" name="name" required autocomplete="name" maxlength="120"><label for="phone">Phone number</label><input id="phone" name="phone" required autocomplete="tel" placeholder="+2547…"><label for="email">Email address</label><input id="email" name="email" type="email" required autocomplete="email"><label for="security_question">Account recovery question</label><select id="security_question" name="security_question" required><option value="">Choose a question</option>@foreach(\App\Support\SecurityQuestions::options() as $key => $question)<option value="{{ $key }}">{{ $question }}</option>@endforeach</select><label for="security_answer">Your private answer</label><input id="security_answer" name="security_answer" required minlength="2" maxlength="120" autocomplete="off"><small>Keep this answer private. It can help restore access if you lose your authenticator and phone.</small>@endif
@if($mode !== 'verify') @if($mode === 'login')<label for="email">Email address</label><input id="email" name="email" type="email" required autocomplete="email">@endif<label for="password">Password</label>@if($mode === 'register')<input id="password" name="password" type="password" required minlength="12" maxlength="200" autocomplete="new-password">@else<input id="password" name="password" type="password" required maxlength="200" autocomplete="current-password">@endif @if($mode === 'register')<label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" maxlength="200" autocomplete="new-password">@endif @else<label for="code">Verification code</label><input id="code" name="code" class="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">@endif
<button type="submit" id="submitBtn">{{ $mode === 'register' ? 'Create account' : ($mode === 'verify' ? 'Verify and continue' : 'Sign in securely') }}</button><div class="message" id="message" role="status" aria-live="polite"></div><noscript><p class="message">JavaScript is switched off in this browser, so signing in is disabled. Turn it on and reload this page.</p></noscript></form>
<div class="auth-foot">@if($mode === 'login')@if(!$cdBrand['custom'])New to RemitOva? <a href="/isp/register">Create an account</a> · @endif<a href="/isp/forgot-password">Forgot password?</a>@elseif($mode === 'register')Already registered? <a href="/isp/login">Sign in</a> — your chosen package opens on the billing page.@else <a href="#" id="resend">Resend code</a>@endif</div><p><a class="back" href="/isp/">← Back to {{ $cdBrand['name'] }}</a></p></main>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
const mode=@json($mode), form=document.querySelector('#authForm'), msg=document.querySelector('#message'), btn=document.querySelector('#submitBtn');
// Site storage can be switched off (sandboxed frame, strict privacy mode). That must never stop the button from working.
const store={get(k){try{return sessionStorage.getItem(k)}catch(e){return null}},set(k,v){try{sessionStorage.setItem(k,v);return true}catch(e){return false}},remove(k){try{sessionStorage.removeItem(k)}catch(e){}}};
const query=new URLSearchParams(location.search), otpUserId=()=>store.get('otp_user_id')||query.get('user_id')||'';
const plan=query.get('plan')||store.get('signup_plan')||'', idle=btn.textContent, busy=mode==='register'?'Creating your account…':mode==='verify'?'Checking the code…':'Signing in…';
const say=t=>{msg.textContent=t||''};
if(mode==='verify'){const notice=store.get('otp_notice');if(notice){say(notice);store.remove('otp_notice')}}
// A social sign-in that could not be completed comes back to this page with a reason (never with details).
const SOCIAL_REASONS={cancelled:'Sign-in was cancelled.',expired:'That sign-in request expired. Please try again.',unavailable:'This sign-in method is not available right now.',failed:'That sign-in could not be completed with the provider. Please try again.',no_email:'That provider did not share an email address, so it cannot be used to sign in here. Use your email and password instead.',exists:'An account already uses that email address. Sign in with your password, then connect the provider on your security page.',admin:'Platform administrators must use the administrator sign-in page.',registration_closed:'There is no account for that email address yet, and this sign-in method cannot create one. Create an account first.'};
const socialReason=new URLSearchParams(location.search).get('social_error');
if(socialReason){say(SOCIAL_REASONS[socialReason]||'That sign-in could not be completed. Please try again.');}
const problem=el=>{const v=el.validity,label=((form.querySelector('label[for="'+el.id+'"]')||{}).textContent||'this field').trim().toLowerCase();if(v.valueMissing)return 'Enter your '+label+'.';if(v.typeMismatch)return 'Enter a valid email address, for example name@example.com.';if(v.tooShort)return 'Use at least '+el.minLength+' characters.';if(v.tooLong)return 'Use at most '+el.maxLength+' characters.';if(v.patternMismatch)return 'Enter the six-digit code sent to you.';return el.validationMessage||'Please check this field.'};
async function post(url,body){
  const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(body)});
  const text=await r.text();let j=null;try{j=JSON.parse(text)}catch(e){}
  if(!j)throw Object.assign(new Error('unreadable'),{status:r.status});
  return {status:r.status,ok:r.ok,data:j};
}
// Already signed in? A package chosen in the public store leads straight to the account's billing page — never to the sign-up form again.
if(mode==='register'&&store.get('netbill_token')){document.documentElement.style.visibility='hidden';location.replace('/isp/reseller/billing'+(plan?'?plan='+encodeURIComponent(plan):''));}
form.addEventListener('submit',async e=>{
  e.preventDefault();
  // The browser's own bubble still appears; the text below stays on the page so a blocked click is never silent.
  const bad=[...form.querySelectorAll('input,select')].find(el=>!el.checkValidity());
  if(bad){say(problem(bad));bad.focus();form.reportValidity();return;}
  say('');
  const body=Object.fromEntries(new FormData(form).entries());
  const url=mode==='register'?'/isp/api/register':mode==='verify'?'/isp/api/otp/verify':'/isp/api/login';
  if(mode==='verify'&&!otpUserId()){say('This verification session has expired. Sign in again to request a new code.');return;}
  if(mode==='verify')body.user_id=otpUserId();
  if(mode==='register'&&plan)body.plan=plan;
  btn.disabled=true;btn.textContent=busy;
  try{
    const res=await post(url,body), j=res.data;
    if(mode==='register'&&j.user_id&&j.verification_required){const saved=store.set('otp_user_id',j.user_id);if(j.message)store.set('otp_notice',j.message);if(plan)store.set('signup_plan',plan);location.href='/isp/verify'+(!saved?'?user_id='+encodeURIComponent(j.user_id)+(plan?'&plan='+encodeURIComponent(plan):''):'');return}
    if(mode==='login'&&j.admin_login){location.href='/isp/admin/login';return}
    if(mode==='login'&&j.verification_required){const saved=store.set('otp_user_id',j.user_id);if(j.message)store.set('otp_notice',j.message);location.href='/isp/verify'+(!saved?'?user_id='+encodeURIComponent(j.user_id)+(plan?'&plan='+encodeURIComponent(plan):''):'');return}
    if(mode==='login'&&j.mfa_required){store.set('mfa_challenge',j.challenge);location.href='/isp/mfa';return}
    if(j.token){
      if(!store.set('netbill_token',j.token)){say('Signed in, but this browser is blocking site data, so the session cannot be kept. Allow site data for this site, then sign in again.');return}
      store.remove('otp_user_id');const chosen=store.get('signup_plan')||plan;store.remove('signup_plan');
      location.href=chosen&&!String(j.redirect||'').includes('plan=')?('/reseller/billing?plan='+encodeURIComponent(chosen)):(j.redirect||'/isp/dashboard');return
    }
    say(j.message||(res.ok?'Please check your details and try again.':'Sign-in failed ('+res.status+'). Please try again.'));
  }catch(err){
    say(err&&err.status?'The server answered in a way this page cannot read ('+err.status+'). Please try again in a moment.':'Unable to connect. Check your internet connection and try again.');
  }finally{btn.disabled=false;btn.textContent=idle}
});
const resend=document.querySelector('#resend');
if(resend)resend.addEventListener('click',async e=>{
  e.preventDefault();
  const userId=otpUserId();
  if(!userId){say('This verification session has expired. Sign in again to request a new code.');return}
  try{
    const r=await fetch('/isp/api/otp/send',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({user_id:userId})});
    const j=await r.json().catch(()=>({}));
    if(!r.ok){say(j.message||'The resend request could not be accepted. Please try again.');return}
    say(j.message||'If your account is eligible, a verification code was requested for its registered contact.');
  }catch(e){say('Unable to request a new code. Please try again.')}
});
</script></body></html>
