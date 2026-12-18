<section id="active" class="hidden">
  <div class="hs-success"><b id="sessionStatus">Payment processing</b><div id="sessionInfo"></div></div>
  <p class="hs-note"><a href="/isp/client/dashboard">Open customer dashboard</a> · <a href="/isp/client/billing">Billing &amp; payments</a></p>
  <details class="hs-more hs-section"><summary>Update your contact details</summary>
    <form id="profileForm"><label>Name</label><input name="name" required maxlength="160"><label>Email</label><input name="email" type="email" maxlength="190"><button class="hs-btn ghost" type="submit" style="margin-top:10px">Save profile</button></form>
  </details>
  <section class="hs-section"><h2>Receipts</h2>
    <form id="receiptFilter" class="hs-filter"><input name="from" type="date" aria-label="From"><input name="to" type="date" aria-label="To"><select name="per_page" aria-label="Rows per page"><option value="20">20</option><option value="50">50</option><option value="100">100</option></select><button class="hs-btn ghost" type="submit">Filter receipts</button></form>
    <button type="button" id="receiptExport" class="hs-btn ghost" style="margin:8px 0">Download filtered receipts CSV</button>
    <div id="receipts"></div><div id="receiptPager" class="hs-pager" aria-label="Receipt pages"></div>
  </section>
  <section class="hs-section"><h2>Need help?</h2>
    <form id="ticketFilter" class="hs-filter"><input name="search" maxlength="120" placeholder="Ticket, subject, or message"><select name="status"><option value="">Any status</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="resolved">Resolved</option></select><select name="category"><option value="">Any topic</option><option value="billing">Billing</option><option value="connection">Connection</option><option value="installation">Installation</option><option value="account">Account</option><option value="general">General</option></select><input name="from" type="date" aria-label="From"><input name="to" type="date" aria-label="To"></form>
    <button class="hs-btn ghost" type="submit" style="margin:6px 0">Filter tickets</button>
    <div id="tickets" aria-live="polite"></div><div id="ticketPager" class="hs-pager" aria-label="Ticket pages"></div>
    <p class="hs-note"><a href="#privacy" id="exportData">Download my personal data</a> · <a href="#privacy" id="eraseData">Delete my account data</a></p>
    <form id="ticketForm" class="hs-section"><label>Topic</label><select name="category"><option value="connection">Connection</option><option value="billing">Billing</option><option value="installation">Installation</option><option value="account">Account</option><option value="general">Other</option></select><label>Subject</label><input name="subject" required maxlength="160"><label>Message</label><textarea name="message" required minlength="10" maxlength="4000"></textarea><button class="hs-btn ghost" type="submit" style="margin-top:10px">Open support ticket</button></form>
  </section>
</section>
<script src="{{ \App\Support\PortalAssets::url('rich-text.js') }}" defer data-rich-text="lazy"></script>
