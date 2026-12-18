@php
    /** Master feature set — portal panels shared by every layout (included from the footer partial so the 11 layouts stay untouched).
        Each panel is a tab target (data-hs-panel); hotspot.js shows one at a time. Feature tabs the reseller switched off are hidden. */
    $terms = $brand['terms_url'] ?? '/terms';
    // On a reseller's own domain the platform's help centre and status page are not served: point the customer at the reseller's contact page.
    $ownDomain = request()->attributes->get('custom_domain') !== null;
@endphp
<div class="hs-wrap hs-extras" id="hsExtras">
  <section class="hs-card hs-extra" id="panelGuest" data-hs-panel="guest" data-hs-feature="guest_pass" hidden>
    <h2>Guest pass</h2><p class="hs-note">Visiting? Enter the pass code the host gave you — no payment needed.</p>
    <form id="guestForm" novalidate><label for="guestCode">Pass code</label><input name="code" id="guestCode" required maxlength="24" autocomplete="off" placeholder="XXXX"><div class="hs-row"><div><label for="guestPhone">Mobile number</label><input name="phone" id="guestPhone" required minlength="7" maxlength="32" autocomplete="tel" placeholder="07…"></div><div><label for="guestName">Name (optional)</label><input name="name" id="guestName" maxlength="120" autocomplete="name"></div></div><button class="hs-btn" type="submit" style="margin-top:14px">Redeem pass</button></form>
  </section>
  <section class="hs-card hs-extra" id="panelTopup" data-hs-panel="topup" hidden>
    <h2>Top-up</h2><p class="hs-note">Add more time to your current session. The new package starts when the current one ends (or now, if it has ended).</p>
    {{-- The method is picked by tapping a logo + name tile and the rail by tapping a pill, exactly like the buy form:
         no drop-downs (hotspot.js fills #topupMethods and the rail set, and keeps the hidden channel input in sync). --}}
    <form id="topupForm" novalidate><label for="topupPackage">Package</label><select name="package_id" id="topupPackage" required></select><span class="hs-rails-label" id="topupMethodLabel" style="display:block;margin:14px 0 6px">Payment method</span><div id="topupMethods" class="hs-methods" role="radiogroup" aria-labelledby="topupMethodLabel"></div><div id="topupRails" class="hs-rails" hidden><span class="hs-rails-label" id="topupRailLabel">Pay with</span><div class="hs-rail-set" role="radiogroup" aria-labelledby="topupRailLabel"></div><input type="hidden" name="channel" id="topupChannel" value="mpesa"></div><div class="hs-row"><div><label for="topupCoupon">Coupon code (optional)</label><input name="coupon_code" id="topupCoupon" maxlength="40" autocomplete="off"></div></div><button class="hs-btn" type="submit" style="margin-top:14px">Pay for top-up</button></form>
    <div id="topupResult" class="hs-note" hidden></div>
  </section>
  <section class="hs-card hs-extra" id="panelSession" data-hs-panel="session" hidden>
    <h2>My session</h2><div id="sessionLive"><p class="hs-note">Loading your session…</p></div>
    <div class="hs-row" id="sessionActions" hidden><div><button type="button" id="autoLoginBtn" class="hs-btn">Connect this device</button></div><div><button type="button" id="autoLoginToggle" class="hs-btn hs-btn-ghost">Auto-login: off</button></div></div>
    <label class="hs-check" for="langSelect"><span>Language</span><select id="langSelect"><option value="en">English</option><option value="sw">Kiswahili</option><option value="fr">Français</option><option value="es">Español</option><option value="de">Deutsch</option></select></label>
  </section>
  <section class="hs-card hs-extra" id="panelReceipts" data-hs-panel="receipts" hidden>
    <h2>Receipts</h2><p class="hs-note">Every payment on this number, with a PDF receipt you can download or forward.</p>
    <div id="receiptList"><p class="hs-note">Loading receipts…</p></div>
  </section>
  <section class="hs-card hs-extra" id="panelSpeed" data-hs-panel="speed" data-hs-feature="speed_test" hidden>
    <h2>Speed test</h2><p class="hs-note">Measures the connection through this hotspot. Results are shared with the operator so they can spot a slow site.</p>
    <div class="hs-row"><div><button type="button" id="speedStart" class="hs-btn">Start test</button></div></div>
    <div id="speedResult" class="hs-speed" hidden></div><h3>Recent results at this site</h3><div id="speedHistory"></div>
  </section>
  <section class="hs-card hs-extra" id="panelSupport" data-hs-panel="support" hidden>
    <h2>Support</h2><div id="supportContacts" class="hs-row"></div>
    <h3>Quick fixes</h3><ul class="hs-tips"><li>No payment prompt? Check the phone number, then press <b>Resend the prompt</b> on the Buy tab.</li><li>Paid but still offline? Open <b>My session</b> and press <b>Connect this device</b>.</li><li>Slow connection? Run the <b>Speed test</b> and share the result with support.</li><li>Switched phones? Sign out of the old device first — a package allows a limited number of devices.</li><li>Need a record of payment? Download the PDF from <b>Receipts</b>.</li></ul>
    <p class="hs-note"><a href="{{ $terms }}" target="_blank" rel="noopener">Terms &amp; conditions</a> · <a href="/isp/privacy" target="_blank" rel="noopener">Privacy policy</a> · @if($ownDomain)<a href="/isp/support" target="_blank" rel="noopener">Contact {{ $brand['business_name'] }}</a>@else<a href="/isp/kb" target="_blank" rel="noopener">Help articles</a> · <a href="/isp/status" target="_blank" rel="noopener">Platform status</a>@endif</p>
    <div class="hs-row"><div><a id="ticketLink" class="hs-btn hs-btn-ghost" href="/isp/client/dashboard">Open a support ticket</a></div></div>
  </section>
  <section class="hs-card hs-extra" id="panelRewards" data-hs-panel="rewards" data-hs-feature="referral" hidden>
    <h2>Rewards</h2><p class="hs-note">Share your code. When a friend buys their first package with it, credit lands on your account.</p>
    <div id="referralBox"><p class="hs-note">Buy a package first to unlock your referral code.</p></div>
  </section>
  <section class="hs-card hs-extra" id="panelAlerts" data-hs-panel="alerts" hidden>
    <h2>Notices</h2><div id="noticeList"><p class="hs-note">No notices yet.</p></div><div class="hs-row"><div><button type="button" id="noticeReadAll" class="hs-btn hs-btn-ghost">Mark all read</button></div></div>
  </section>
</div>
<div id="hsCookieConsent" class="hs-consent" hidden><p>We use essential cookies to keep you signed in and, with your consent, analytics cookies to improve the portal. <a href="/isp/privacy" target="_blank" rel="noopener">Privacy policy</a></p><div class="hs-row"><div><button type="button" id="consentAll" class="hs-btn">Accept all</button></div><div><button type="button" id="consentEssential" class="hs-btn hs-btn-ghost">Essential only</button></div></div></div>
<button type="button" id="themeToggle" class="hs-theme-toggle" aria-label="Switch dark mode" title="Switch dark mode"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg></button>
