@php
    /** Data-subject request form (AM.169): posts to /api/public/ext/dsr; the admin DSR queue lists it (dsr_requests).
        $slug: optional reseller slug (?reseller=) so the request can be routed to the right operator. */
    $types = ['access_export' => 'Access / export a copy of my data', 'rectification' => 'Correct my details', 'erasure' => 'Delete my data', 'restriction' => 'Restrict processing', 'objection' => 'Object to marketing / processing', 'portability' => 'Portability (move my data)'];
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Data-subject request') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.dsr-grid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:18px;align-items:start}@media(max-width:860px){.dsr-grid{grid-template-columns:1fr}}.dsr-aside{background:#fff;border-radius:17px;padding:22px;box-shadow:0 8px 24px #122e6210;font-size:13.5px;line-height:1.7;color:#2d3b5a}.dsr-aside h3{font:800 16px Manrope;margin:0 0 8px;color:#0c1b42}.dsr-aside ol{padding-left:18px;margin:6px 0}.fine{font-size:12px;color:#61708b}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="dsr-grid">
        <div class="prose">
          <h2>Tell us what you need</h2>
          <form id="dsrForm" class="form-grid" novalidate>
            <div class="row"><label>Full name<input name="name" required maxlength="120" autocomplete="name"></label><label>E-mail address<input name="email" type="email" required maxlength="190" autocomplete="email" placeholder="you@example.com"></label></div>
            <div class="row"><label>Mobile number (the one you buy bundles with)<input name="phone" minlength="7" maxlength="32" autocomplete="tel" placeholder="07… or +2547…"></label><label>I am asking for<select name="type" required>@foreach($types as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label></div>
            <label>Network / operator (optional)<input name="reseller_slug" maxlength="80" value="{{ $slug }}" placeholder="e.g. kahawa-mtaani" autocomplete="off"></label>
            <label>What would you like us to do?<textarea name="details" required minlength="10" maxlength="2000" placeholder="For example: delete my account and every session record for 0712 345 678, or send me a copy of my payment history."></textarea></label>
            <label class="check" style="display:flex;gap:10px;align-items:flex-start;font-size:13px"><input type="checkbox" name="consent" value="1" required style="width:auto;margin-top:3px"> I confirm this is my own data or I am authorised to act for the person named, and I agree to the <a href="/isp/privacy">privacy policy</a>.</label>
            <button type="submit">Send request</button>
            <p id="dsrMsg" class="msg" role="status" aria-live="polite"></p>
          </form>
        </div>
        <aside class="dsr-aside">
          <h3>What happens next</h3>
          <ol>
            <li>You receive a reference (DSR-XXXXXX) immediately.</li>
            <li>We verify the request against the number or e-mail on file.</li>
            <li>A data-protection answer within 30 days - usually within a week.</li>
          </ol>
          <p class="fine">Prefer e-mail? Write to <a href="mailto:{{ $doc['platform']['support_email'] }}?subject=Data-subject%20request">{{ $doc['platform']['support_email'] }}</a>. Retention periods and your rights are in the <a href="/isp/privacy-center">privacy centre</a>.</p>
        </aside>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
<script src="{{ \App\Support\PortalAssets::url('rich-text.js') }}" defer data-rich-text="lazy"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.querySelector('#dsrForm').addEventListener('submit',async e=>{e.preventDefault();const m=document.querySelector('#dsrMsg');m.textContent='';m.className='msg';const f=e.target,b=f.querySelector('button[type=submit]');b.disabled=true;const body=Object.fromEntries(new FormData(f).entries());body.consent=f.querySelector('[name=consent]').checked;try{const r=await fetch('/isp/api/public/ext/dsr',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(body)}),j=await r.json().catch(()=>({}));if(!r.ok)throw Error(j.message||'Unable to send the request right now.');m.textContent=(j.message||'Received.')+' Your reference is '+j.reference+'.';m.className='ok';f.reset()}catch(x){m.textContent=x.message}finally{b.disabled=false}});
</script>
</body>
</html>
