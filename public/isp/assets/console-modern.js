/* Small progressive enhancements shared by the console views. No API calls or chart runtime. */
(function () {
  'use strict';

  const FIELD_SELECTOR = [
    'input:not([type="hidden"]):not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="image"]):not([type="checkbox"]):not([type="radio"])',
    'select',
    'textarea',
  ].join(',');

  const FIELD_NAMES = {
    to: 'Recipient',
    name: 'Name',
    email: 'E-mail',
    phone: 'Phone number',
    role: 'Role',
    code: 'Code',
    method: 'Payment method',
    reseller_id: 'Reseller',
    plan_id: 'Package',
    isp_client_id: 'Client',
    client_id: 'Client ID',
    router_id: 'Router ID',
    to_router_id: 'Destination router ID',
    sales_point_id: 'Site',
    amount_minor: 'Amount in minor units',
    price_shillings: 'Price in shillings',
    validity_amount: 'Validity amount',
    quantity: 'Quantity',
    speed_mbps: 'Download speed in Mbps',
    speed_up_mbps: 'Upload speed in Mbps',
    api_port: 'API port',
    api_user: 'Router API username',
    api_pass: 'Router API password',
    mac_address: 'MAC address',
    static_ip: 'Static IP address',
    statement: 'Statement file',
    otp: 'One-time code',
    q: 'Search',
  };

  function fieldLabel(control) {
    const placeholder = control.getAttribute('placeholder');
    const semanticName = FIELD_NAMES[control.name] || FIELD_NAMES[control.id] || control.name || control.id;
    const exampleOnly = placeholder && /^(?:e\.?g\.?\s*)?[\d.,+-]+$/.test(placeholder.trim());
    const source = control.getAttribute('aria-label')
      || control.getAttribute('title')
      || (placeholder && !exampleOnly ? placeholder : semanticName)
      || semanticName;
    if (!source) return '';
    return String(source)
      .replace(/[_-]+/g, ' ')
      .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
      .replace(/\s+/g, ' ')
      .replace(/\b(api|sms|mpesa|id|ip|mac|csv|url|otp|kpi|kyc|radius|2fa|dns|ssl|smtp|pdf)\b/gi, (word) => word.toUpperCase())
      .replace(/^./, (first) => first.toUpperCase());
  }

  function hasLabel(control) {
    if (control.labels && control.labels.length) return true;
    return Boolean(control.closest && control.closest('label'));
  }

  function enhanceControl(control) {
    if (!control || control.dataset.consoleFieldLabelled === '1' || hasLabel(control)) return;
    const owner = control.closest && control.closest('form, .panel, .admin-head');
    if (!owner) return;
    const panel = control.closest('[data-panel-section]');
    const activeSection = document.body && document.body.dataset.consoleSection;
    if (panel && activeSection && !panel.dataset.panelSection.split(/\s+/).includes(activeSection)) return;
    const text = fieldLabel(control);
    if (!text) return;

    // Keep compact navigation searches and inline table editors in place, but give them a usable name.
    if (control.closest('.drawer-search, table')) {
      if (!control.hasAttribute('aria-label')) control.setAttribute('aria-label', text);
      control.dataset.consoleFieldLabelled = '1';
      return;
    }

    const parent = control.parentNode;
    if (!parent) return;
    const label = document.createElement('label');
    label.className = 'console-field-label';
    label.appendChild(document.createTextNode(text));
    parent.insertBefore(label, control);
    label.appendChild(control);
    control.dataset.consoleFieldLabelled = '1';
  }

  function enhanceControls(root) {
    if (!root || root.nodeType !== 1) return;
    if (root.matches && root.matches(FIELD_SELECTOR)) enhanceControl(root);
    if (root.querySelectorAll) root.querySelectorAll(FIELD_SELECTOR).forEach(enhanceControl);
  }

  function setupFieldLabels() {
    enhanceControls(document.documentElement);
    if (!window.MutationObserver || !document.body) return;
    const observer = new MutationObserver((records) => {
      records.forEach((record) => {
        if (record.type === 'attributes') {
          enhanceControls(document.body);
          return;
        }
        record.addedNodes.forEach((node) => enhanceControls(node));
      });
    });
    observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-console-section'] });
  }

  function setupClientNavigation() {
    const sidebar = document.querySelector('#clientSidebar');
    const toggle = document.querySelector('#sidebarToggle');
    if (!sidebar || !toggle) return;

    const nav = sidebar.querySelector('nav');
    const links = nav ? Array.from(nav.querySelectorAll('a')) : [];
    let backdrop = document.querySelector('.client-sidebar-backdrop');
    if (!backdrop) {
      backdrop = document.createElement('button');
      backdrop.type = 'button';
      backdrop.className = 'client-sidebar-backdrop';
      backdrop.setAttribute('aria-label', 'Close navigation');
      backdrop.hidden = true;
      sidebar.insertAdjacentElement('afterend', backdrop);
    }

    sidebar.setAttribute('tabindex', '-1');
    toggle.setAttribute('aria-controls', 'clientSidebar');
    toggle.setAttribute('aria-expanded', 'false');

    function compactLayout() {
      return window.matchMedia ? window.matchMedia('(max-width: 760px)').matches : window.innerWidth <= 760;
    }

    function setOpen(open, returnFocus) {
      const active = Boolean(open && compactLayout());
      document.body.classList.toggle('sidebar-open', active);
      toggle.setAttribute('aria-expanded', active ? 'true' : 'false');
      toggle.setAttribute('aria-label', active ? 'Close navigation' : 'Open navigation');
      toggle.textContent = active ? '✕' : '☰';
      backdrop.hidden = !active;
      if (active) {
        const firstLink = nav && nav.querySelector('a[href]');
        if (firstLink) firstLink.focus({ preventScroll: true });
      } else if (returnFocus) {
        toggle.focus({ preventScroll: true });
      }
    }

    function setActiveLink(active, locationLink) {
      links.forEach((link) => {
        const selected = link === active;
        link.classList.toggle('active', selected);
        if (selected) link.setAttribute('aria-current', locationLink ? 'location' : 'page');
        else link.removeAttribute('aria-current');
      });
    }

    function syncActiveLink() {
      const hash = window.location.hash;
      let active = hash ? links.find((link) => link.getAttribute('href') === hash) : null;
      if (!active) active = links.find((link) => link.getAttribute('href') === '/isp/client/dashboard');
      setActiveLink(active, Boolean(hash && active));
    }

    if (window.IntersectionObserver) {
      const observed = links
        .filter((link) => link.hash && link.hash.length > 1)
        .map((link) => document.getElementById(link.hash.slice(1)))
        .filter(Boolean);
      const observer = new IntersectionObserver((entries) => {
        const current = entries
          .filter((entry) => entry.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
        if (!current) return;
        const active = links.find((link) => link.getAttribute('href') === '#' + current.target.id);
        if (active) setActiveLink(active, true);
      }, { rootMargin: '-18% 0px -66% 0px', threshold: 0 });
      observed.forEach((section) => observer.observe(section));
    }

    toggle.onclick = () => setOpen(!document.body.classList.contains('sidebar-open'));
    backdrop.onclick = () => setOpen(false, true);
    links.forEach((link) => link.addEventListener('click', () => setOpen(false, compactLayout())));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
        event.preventDefault();
        setOpen(false, true);
      }
    });
    window.addEventListener('resize', () => { if (!compactLayout()) setOpen(false); });
    window.addEventListener('hashchange', syncActiveLink);
    syncActiveLink();
  }

  function init() {
    setupFieldLabels();
    setupClientNavigation();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
