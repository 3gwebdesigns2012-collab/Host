<form id="checkoutForm" novalidate>
  <div id="orderSummary" class="hs-order" hidden></div>
  {{-- Round 4: bundles are chosen by tapping a card (partials.packages); this select stays in the form as the submitted
       package_id and as the data source for the compare / unit-price helpers, but it is never shown. --}}
  <select name="package_id" id="packages" hidden aria-hidden="true" tabindex="-1"><option value="">Choose a bundle</option></select>
  <div class="hs-method-row"><div class="hs-section-pill"><span>Payment method</span></div><div id="methods" class="hs-methods" role="radiogroup" aria-label="Payment method"></div><small id="methodNote" class="hs-note" hidden></small></div>
  <p id="returningNote" class="hs-note" hidden>Welcome back — this number is already registered. Choose your package and pay; no sign-up needed.</p>
  {{-- Mobile-money rail for the methods that can collect on more than one network: tap-to-select buttons, never a
       drop-down (hotspot.js fills .hs-rail-set and keeps the hidden input in sync). --}}
  <div id="channelWrap" class="hs-rails" hidden><span class="hs-rails-label" id="channelLabel">Pay with</span><div class="hs-rail-set" role="radiogroup" aria-labelledby="channelLabel"></div><input type="hidden" name="channel" id="channelInput" value="mpesa"></div>
  <div class="hs-identity">
    <div><label for="phone">Mobile number</label><input name="phone" id="phone" required minlength="7" maxlength="32" autocomplete="tel" inputmode="tel" placeholder="07…"></div>
    <div id="signupFields">
      <p id="signupIntro" class="hs-note">New here? Tell us who you are — you only do this once.</p>
      <div class="hs-signup-fields"><div><label for="name">Your name</label><input name="name" id="name" maxlength="120" autocomplete="name" placeholder="Your name"></div><div><label for="email">Your e-mail (optional)</label><input name="email" id="email" type="email" maxlength="120" autocomplete="email" placeholder="you@example.com"></div></div>
      <div class="hs-checks">
        <label class="hs-check" for="termsAgree"><input type="checkbox" id="termsAgree" required> I agree to the <a href="{{ $brand['terms_url'] ?? '/terms' }}" target="_blank" rel="noopener">Terms and Conditions</a></label>
        <label class="hs-check" for="marketingOptIn"><input type="checkbox" name="marketing_opt_in" id="marketingOptIn" value="1"> Get latest offers &amp; updates</label>
      </div>
    </div>
  </div>
  <div id="couponWrap" hidden><label for="couponCode">Coupon or promo code</label><div class="hs-row"><div><input name="coupon_code" id="couponCode" maxlength="40" autocomplete="off" placeholder="e.g. WELCOME10"></div><div><button type="button" id="couponApply" class="hs-btn hs-btn-ghost">Apply</button></div></div></div>
  <button class="hs-btn hs-cta" type="submit" id="payButton">Connect now</button>
  <div id="otpWrap" class="hs-stk" hidden>
    <p id="otpText" class="hs-note"></p>
    <div class="hs-row"><div><label for="otpCode">6-digit code from the SMS</label><input id="otpCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••"></div><div><button type="button" class="hs-btn" id="otpVerify">Verify and pay</button> <button type="button" class="hs-btn hs-btn-ghost" id="otpResend">Resend code</button> <button type="button" class="hs-btn hs-btn-ghost" id="otpCancel">Change number</button></div></div>
  </div>
  <div id="stkStatus" class="hs-stk" hidden><p id="stkText" class="hs-note"></p><div class="hs-row"><div><button type="button" id="stkResend" class="hs-btn hs-btn-ghost">Resend the prompt</button></div><div><button type="button" id="stkCancel" class="hs-btn hs-btn-ghost">Cancel</button></div></div></div>
  <p class="hs-note">Have a code? <a href="#redeem" id="showVoucher">Redeem a voucher</a> · Need a receipt later? Open <b>Receipts</b>.</p>
</form>
