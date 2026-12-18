<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Recover two-factor access · {{ \App\Support\CustomDomain::brandForView()['name'] }}</title>
  <link rel="stylesheet" href="/isp/assets/site.css">
  <style>
    body{min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#071b57,#0754e8)}
    .box{width:min(500px,calc(100% - 28px));padding:28px;background:#fff;border-radius:20px;box-shadow:0 25px 80px #00143f66}
    .box h1{font-size:26px;margin:10px 0}.box p{color:#63728f;line-height:1.55}
    .box label{display:block;margin:13px 0 5px;font-size:13px;font-weight:800}
    .box input,.box select{width:100%;padding:13px;border:1px solid #dce4f1;border-radius:10px;font:inherit;background:#fff}
    .box button{width:100%;margin-top:16px;padding:13px;border:0;border-radius:10px;background:#0754e8;color:#fff;font-weight:800}
    .msg{min-height:44px;color:#53627d}.back{font-size:13px;font-weight:700;color:#0754e8}
  </style>
</head>
<body>
  <main class="box">
    <a class="brand" href="/isp/">◉ <b>{{ \App\Support\CustomDomain::brandForView()['name'] }}</b></a>
    <h1>Recover two-factor access</h1>
    <p>Use your account password and the private answer you chose at registration. If they match, two-factor will be reset and active sessions signed out.</p>
    <form id="recoveryForm" novalidate>
      <label for="email">Account e-mail</label><input id="email" name="email" type="email" autocomplete="username" required maxlength="190">
      <label for="password">Account password</label><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="200">
      <label for="security_question">Security question</label>
      <select id="security_question" name="security_question" required><option value="">Choose your question</option>@foreach(\App\Support\SecurityQuestions::options() as $key => $question)<option value="{{ $key }}">{{ $question }}</option>@endforeach</select>
      <label for="security_answer">Your answer</label><input id="security_answer" name="security_answer" autocomplete="off" required minlength="2" maxlength="120">
      <button type="submit" id="submit">Check recovery details</button>
    </form>
    <p id="message" class="msg" role="status" aria-live="polite"></p>
    <a class="back" href="/isp/login">← Back to sign in</a>
  </main>
  <script nonce="{{ request()->attributes->get('csp_nonce') }}">
    const form=document.querySelector('#recoveryForm'),button=document.querySelector('#submit'),message=document.querySelector('#message');
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      const invalid=Array.from(form.querySelectorAll('input,select')).find(field=>!field.checkValidity());
      if(invalid){invalid.reportValidity();invalid.focus();return;}
      button.disabled=true;button.textContent='Checking…';message.textContent='';
      try{
        const response=await fetch('/isp/api/auth/2fa/recover',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(form)))});
        const result=await response.json().catch(()=>({}));
        if(!response.ok)throw new Error(result.message||'Could not process the recovery request.');
        message.textContent=result.message||'If the details matched, two-factor was reset. Sign in again.';
      }catch(error){message.textContent=error.message||'Could not reach the server. Try again.';}
      finally{button.disabled=false;button.textContent='Check recovery details';}
    });
  </script>
</body>
</html>
