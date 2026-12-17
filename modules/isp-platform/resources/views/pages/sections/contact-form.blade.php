@php
    /** Contact details shown here come from the platform settings (admin → Settings → Contact). */
    $contact = $site['contact'] ?? [];
    $phone = trim((string)($contact['phone'] ?? '')); $whatsapp = trim((string)($contact['whatsapp'] ?? '')); $email = trim((string)($contact['email'] ?? ''));
    $supportEmail = trim((string)($contact['support_email'] ?? '')) ?: $email; $salesEmail = trim((string)($contact['sales_email'] ?? '')) ?: $email;
    $address = trim((string)($contact['address'] ?? '')); $hours = trim((string)($contact['hours'] ?? '')); $status = trim((string)($contact['network_status'] ?? ''));
    $tel = static fn(string $p): string => 'tel:'.preg_replace('/[^+\d]/', '', $p);
    $wa = static fn(string $p): string => \App\Support\SiteContent::whatsapp($p, 'Hello RemitOva, I would like to know more about internet billing packages.');
@endphp
<section class="section-wrap content-section" id="form">
  <div class="contact-grid">
    <div class="contact-card">
      <h2>Talk to the team</h2>
      @if($phone !== '')<div class="contact-row"><b class="ico">☎</b><div><strong>Call or WhatsApp</strong><span><a href="{{ $tel($phone) }}">{{ $phone }}</a>@if($whatsapp !== '' && $whatsapp !== $phone) · WhatsApp <a href="{{ $wa($whatsapp) }}" target="_blank" rel="noopener">{{ $whatsapp }}</a>@elseif($whatsapp !== '') · <a href="{{ $wa($whatsapp) }}" target="_blank" rel="noopener">WhatsApp us</a>@endif @if($hours !== '') · {{ $hours }} @endif</span></div></div>@endif
      @if($email !== '')<div class="contact-row"><b class="ico">✉</b><div><strong>Email</strong><span><a href="mailto:{{ $email }}">{{ $email }}</a>@if($salesEmail !== $email) · sales <a href="mailto:{{ $salesEmail }}">{{ $salesEmail }}</a>@endif @if($supportEmail !== $email && $supportEmail !== $salesEmail) · support <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>@endif · replies within one business day</span></div></div>@endif
      @if($address !== '')<div class="contact-row"><b class="ico">⌖</b><div><strong>Office</strong><span>{{ $address }} · appointments available for router installation</span></div></div>@endif
      @if($status !== '')<div class="contact-row"><b class="ico">◉</b><div><strong>Network status</strong><span>{{ $status }} · <a href="/isp/support">status and support</a></span></div></div>@endif
      <div class="contact-row"><b class="ico">♟</b><div><strong>Become an operator</strong><span>Run your own branded hotspot or WLAN business on {{ $site['brand']['name'] }}. <a href="/isp/register">Create an account</a> or <a href="/isp/pricing">see billing packages</a>.</span></div></div>
    </div>
    <div class="contact-card">
      <h2>Send a message</h2>
      <form id="contactForm" class="form-grid" novalidate>
        <div class="row"><label>Full name<input name="name" required maxlength="120" autocomplete="name"></label><label>Phone / WhatsApp<input name="phone" required minlength="7" maxlength="32" autocomplete="tel" placeholder="+2547…"></label></div>
        <div class="row"><label>Email address<input name="email" type="email" required maxlength="190" autocomplete="email"></label><label>I am interested in<select name="topic"><option>Hotspot billing for my venue</option><option>WLAN / PPPoE billing</option><option>Payments, SnapCashPay or M-Pesa integration</option><option>Becoming a RemitOva operator</option><option>Support for my account</option><option>Other</option></select></label></div>
        <div class="row"><label>Location / town<select name="area"><option>Nairobi</option><option>Kiambu</option><option>Machakos</option><option>Kajiado</option><option>Mombasa</option><option>Kisumu</option><option>Nakuru</option><option>Eldoret</option><option>Thika</option><option>Other (mention in message)</option></select></label><label>Number of routers<select name="routers"><option>1</option><option>2–5</option><option>6–25</option><option>More than 25</option></select></label></div>
        <label>Message<textarea name="message" required minlength="10" maxlength="4000" placeholder="Tell us about your sites, routers, how many customers you serve and what you need."></textarea></label>
        <button type="submit">Send message</button>
        <p id="contactMsg" class="msg" role="status" aria-live="polite"></p>
      </form>
    </div>
  </div>
</section>
<script src="{{ \App\Support\PortalAssets::url('rich-text.js') }}" defer data-rich-text="lazy"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.querySelector('#contactForm').addEventListener('submit',async e=>{e.preventDefault();const m=document.querySelector('#contactMsg');m.textContent='';m.className='msg';const f=e.target,b=f.querySelector('button');b.disabled=true;const body=Object.fromEntries(new FormData(f).entries());try{const r=await fetch('/isp/api/contact',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(body)}),j=await r.json().catch(()=>({}));if(!r.ok)throw Error(j.message||'Unable to send your message right now.');m.textContent=j.message||'Thanks — we received your message and will reply within one business day.';m.className='ok';f.reset()}catch(x){m.textContent=x.message}finally{b.disabled=false}});
</script>
