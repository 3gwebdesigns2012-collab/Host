<section id="redeem" class="hidden">
  <div class="hs-section-pill"><span>Redeem a voucher</span></div>
  <p>Enter the code printed on your card and your mobile number.</p>
  <form id="redeemForm" novalidate>
    <label for="code">Voucher code</label><input name="code" id="code" class="hs-code" required minlength="10" maxlength="24" autocomplete="one-time-code" placeholder="XXXX-XXXX-XXXX">
    <label for="vphone">Mobile number</label><input name="phone" id="vphone" required minlength="7" maxlength="32" autocomplete="tel" placeholder="07…">
    <label for="vname">Name (optional)</label><input name="name" id="vname" maxlength="120" autocomplete="name">
    <button class="hs-btn hs-cta" type="submit">Redeem voucher</button>
    <p class="hs-note"><a href="#shop" id="showShop">Buy a package instead</a></p>
  </form>
</section>
