(() => {
  'use strict';

  const CART_KEY = 'remitova_guest_shop_cart_v1';
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
  const money = (minor) => `KES ${new Intl.NumberFormat('en-KE', { maximumFractionDigits: 0 }).format(Math.round(Number(minor || 0) / 100))}`;

  function readCart() {
    try {
      const parsed = JSON.parse(localStorage.getItem(CART_KEY) || '[]');
      if (!Array.isArray(parsed)) return [];
      const byId = new Map();
      parsed.forEach((row) => {
        const id = Number(row && row.id);
        const quantity = Number(row && row.quantity);
        if (!Number.isSafeInteger(id) || id < 1 || !Number.isSafeInteger(quantity) || quantity < 1) return;
        byId.set(id, Math.min(10, (byId.get(id) || 0) + quantity));
      });
      return Array.from(byId, ([id, quantity]) => ({ id, quantity })).slice(0, 20);
    } catch (_) {
      return [];
    }
  }

  function saveCart(cart) {
    try { localStorage.setItem(CART_KEY, JSON.stringify(cart)); } catch (_) { /* Browsing still works when storage is unavailable. */ }
    updateCartCounts();
  }

  function updateCartCounts() {
    const count = readCart().reduce((sum, row) => sum + row.quantity, 0);
    document.querySelectorAll('[data-shop-cart-count]').forEach((node) => { node.textContent = String(count); });
  }

  async function api(url, options = {}) {
    const response = await fetch(url, { cache: 'no-store', ...options, headers: { Accept: 'application/json', ...(options.headers || {}) } });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
      const validation = body.errors ? Object.values(body.errors).flat().filter(Boolean).join(' ') : '';
      throw new Error(validation || body.message || `Request failed (${response.status}).`);
    }
    return body;
  }

  function updateImage(button, main) {
    if (!button || !main) return;
    const src = button.getAttribute('data-src');
    if (!src) return;
    main.src = src;
    main.alt = button.getAttribute('data-alt') || main.alt;
    const group = button.parentElement;
    if (group) group.querySelectorAll('[data-shop-image-button], [data-shop-gallery-image]').forEach((item) => item.classList.toggle('is-active', item === button));
  }

  function bindImageButtons() {
    document.querySelectorAll('[data-shop-image-button]').forEach((button) => {
      button.addEventListener('click', () => updateImage(button, button.closest('[data-shop-product-card]')?.querySelector('[data-shop-main-image]')));
    });
    const galleryMain = document.querySelector('#shopGalleryMain');
    document.querySelectorAll('[data-shop-gallery-image]').forEach((button) => button.addEventListener('click', () => updateImage(button, galleryMain)));
  }

  function bindAddButtons() {
    document.querySelectorAll('[data-shop-add]').forEach((button) => {
      button.addEventListener('click', () => {
        const id = Number(button.dataset.productId);
        if (!Number.isSafeInteger(id) || id < 1) return;
        const quantityInput = (button.closest('.shop-product-detail') || button.closest('[data-shop-product-card]'))?.querySelector('#shopProductQuantity');
        const requested = quantityInput ? Math.max(1, Math.min(10, Number(quantityInput.value) || 1)) : 1;
        const cart = readCart();
        const current = cart.find((row) => row.id === id);
        if (current) current.quantity = Math.min(10, current.quantity + requested);
        else if (cart.length < 20) cart.push({ id, quantity: requested });
        else { window.alert('A cart can contain up to 20 different products.'); return; }
        saveCart(cart);
        const original = button.textContent;
        button.textContent = 'Added to cart ✓';
        button.setAttribute('aria-live', 'polite');
        window.setTimeout(() => { if (button.isConnected) button.textContent = original; }, 1400);
      });
    });
  }

  function renderCartItems(container, cart, products, { allowEdit = false } = {}) {
    const byId = new Map(products.map((product) => [Number(product.id), product]));
    if (!cart.length) {
      container.innerHTML = '<div class="shop-empty-cart"><h2>Your cart is empty</h2><p>Explore the shop and add the equipment you need.</p><a class="shop-button shop-button-blue" href="/isp/shop">Browse products</a></div>';
      return { subtotal: 0, orderable: false, missing: 0 };
    }
    let subtotal = 0;
    let orderable = true;
    let missing = 0;
    container.innerHTML = cart.map((row) => {
      const product = byId.get(row.id);
      if (!product) {
        orderable = false;
        missing += 1;
        return `<article class="shop-cart-row"><div class="shop-cart-thumb">⌁</div><div class="shop-cart-info"><strong>This item is no longer available</strong><small>Remove it to continue.</small></div><div><button type="button" class="shop-cart-remove" data-cart-remove="${row.id}">Remove</button></div></article>`;
      }
      const quantity = Math.min(10, Math.max(1, Number(row.quantity) || 1));
      const line = Number(product.price_minor) * quantity;
      subtotal += line;
      const available = Boolean(product.orderable) && Number(product.stock_on_hand) >= quantity;
      if (!available) orderable = false;
      const availability = !product.stock_verified ? 'Inventory confirmation pending — checkout unavailable' : (Number(product.stock_on_hand) < quantity ? `Only ${Number(product.stock_on_hand)} confirmed unit(s) available` : 'Stock confirmed');
      const image = product.image ? `<img src="${esc(product.image)}" alt="${esc(product.name)}" loading="lazy" width="100" height="100">` : '⌁';
      const controls = allowEdit ? `<div class="shop-cart-controls"><button type="button" data-cart-quantity="${row.id}" data-delta="-1" aria-label="Decrease quantity">−</button><input type="number" min="1" max="10" value="${quantity}" data-cart-input="${row.id}" aria-label="Quantity of ${esc(product.name)}"><button type="button" data-cart-quantity="${row.id}" data-delta="1" aria-label="Increase quantity">+</button><button type="button" class="shop-cart-remove" data-cart-remove="${row.id}">Remove</button></div>` : `<small>${quantity} × ${money(product.price_minor)}</small>`;
      return `<article class="shop-cart-row"><a class="shop-cart-thumb" href="${esc(product.url)}">${image}</a><div class="shop-cart-info"><strong><a href="${esc(product.url)}">${esc(product.name)}</a></strong><small>${esc(product.sku)} · ${esc(availability)}</small>${controls}</div><strong class="shop-cart-price">${money(line)}</strong></article>`;
    }).join('');
    return { subtotal, orderable, missing };
  }

  function bindCartControls(container) {
    container.addEventListener('click', (event) => {
      const remove = event.target.closest('[data-cart-remove]');
      const quantity = event.target.closest('[data-cart-quantity]');
      if (!remove && !quantity) return;
      const id = Number((remove || quantity).dataset.cartRemove || (remove || quantity).dataset.cartQuantity);
      const cart = readCart();
      const row = cart.find((item) => item.id === id);
      if (!row) return;
      if (remove) saveCart(cart.filter((item) => item.id !== id));
      else row.quantity = Math.max(1, Math.min(10, row.quantity + Number(quantity.dataset.delta || 0)));
      if (quantity) saveCart(cart);
      document.dispatchEvent(new CustomEvent('shop-cart-updated'));
    });
    container.addEventListener('change', (event) => {
      const input = event.target.closest('[data-cart-input]');
      if (!input) return;
      const id = Number(input.dataset.cartInput);
      const cart = readCart();
      const row = cart.find((item) => item.id === id);
      if (!row) return;
      row.quantity = Math.max(1, Math.min(10, Number(input.value) || 1));
      saveCart(cart);
      document.dispatchEvent(new CustomEvent('shop-cart-updated'));
    });
  }

  let cartPageControlsBound = false;
  let cartCheckoutGuardBound = false;
  async function loadCartPage() {
    const container = document.querySelector('[data-shop-cart-items]');
    if (!container) return;
    if (!cartPageControlsBound) {
      bindCartControls(container);
      document.addEventListener('shop-cart-updated', () => { loadCartPage(); });
      cartPageControlsBound = true;
    }
    const checkout = document.querySelector('#shopCartCheckout');
    if (checkout && !cartCheckoutGuardBound) {
      checkout.addEventListener('click', (event) => {
        if (checkout.getAttribute('aria-disabled') === 'true') {
          event.preventDefault();
          document.querySelector('#shopCartGate')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      });
      cartCheckoutGuardBound = true;
    }
    const cart = readCart();
    if (!cart.length) {
      renderCartItems(container, [], []);
      if (checkout) {
        checkout.classList.add('shop-button-muted');
        checkout.setAttribute('aria-disabled', 'true');
      }
      document.querySelector('#shopCartGate').textContent = 'Your cart is empty.';
      document.querySelector('#shopCartDelivery').textContent = '—';
      return;
    }
    try {
      const ids = cart.map((row) => row.id).join(',');
      const [catalog, options] = await Promise.all([api(`/isp/api/shop/catalog?ids=${encodeURIComponent(ids)}`), api('/isp/api/shop/checkout-options')]);
      const summary = renderCartItems(container, cart, catalog.products, { allowEdit: true });
      document.querySelector('#shopCartSubtotal').textContent = money(summary.subtotal);
      const fee = options.delivery_fee_minor;
      document.querySelector('#shopCartDelivery').textContent = fee === null ? 'Not configured' : money(fee);
      document.querySelector('#shopCartTotal').textContent = money(summary.subtotal + (fee === null ? 0 : Number(fee)));
      const ready = Boolean(options.ready) && summary.orderable && summary.missing === 0 && options.payment_methods.length > 0;
      if (checkout) {
        checkout.classList.toggle('shop-button-muted', !ready);
        checkout.setAttribute('aria-disabled', ready ? 'false' : 'true');
      }
      const gate = document.querySelector('#shopCartGate');
      if (gate) {
        if (!options.ready) gate.textContent = 'Checkout stays disabled until the administrator configures the delivery fee and covered areas.';
        else if (summary.missing) gate.textContent = 'One or more items are no longer available. Remove them before continuing.';
        else if (!summary.orderable) gate.textContent = 'At least one item still needs stock verification or does not have enough confirmed stock.';
        else if (!options.payment_methods.length) gate.textContent = 'No payment method is enabled yet. Please contact the shop team.';
        else gate.textContent = `Delivery areas: ${options.delivery_regions.join(', ')}.`;
      }
    } catch (error) {
      container.innerHTML = `<p class="shop-form-error">${esc(error.message || 'The catalogue could not be refreshed.')}</p><button type="button" class="shop-button shop-button-outline-dark" data-cart-refresh>Try again</button>`;
      container.querySelector('[data-cart-refresh]')?.addEventListener('click', () => window.location.reload());
    }
  }

  function moneyInput(value) { return value === null || value === undefined ? '—' : money(value); }

  function deliveryLocationOptions(locations, current = '') {
    const groups = new Map();
    (Array.isArray(locations) ? locations : []).forEach((raw) => {
      const value = String(raw || '').trim();
      if (!value) return;
      const parts = value.split(/\s*[|>]\s*/).map((part) => part.trim()).filter(Boolean);
      const county = parts.length > 1 ? parts[0] : 'Saved areas';
      const label = parts.length > 1 ? parts.slice(1).join(' · ') : value;
      if (!groups.has(county)) groups.set(county, []);
      groups.get(county).push({ value, label });
    });
    const options = Array.from(groups, ([county, areas]) => `<optgroup label="${esc(county)}">${areas.map((area) => `<option value="${esc(area.value)}" ${area.value === current ? 'selected' : ''}>${esc(area.label)}</option>`).join('')}</optgroup>`).join('');
    return `<option value="">Choose county, sub-county or town</option>${options}`;
  }

  async function loadCheckout() {
    const form = document.querySelector('#shopCheckoutForm');
    if (!form) return;
    const gate = document.querySelector('#shopCheckoutGate');
    const orderItems = document.querySelector('[data-shop-checkout-items]');
    const placeButton = document.querySelector('#shopPlaceOrder');
    const errorBox = document.querySelector('#shopCheckoutError');
    let catalogProducts = [];
    let options = null;
    let checkoutStockReady = false;
    let settingsReady = form.dataset.checkoutReady === '1';
    const cart = readCart();
    if (!cart.length) {
      orderItems.innerHTML = '<div class="shop-empty-cart"><h2>Your cart is empty</h2><p>Add something before checking out.</p><a class="shop-button shop-button-blue" href="/isp/shop">Browse products</a></div>';
      if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'There are no items in your cart.'; gate.querySelector('span').textContent = 'Add a product before you continue.'; }
      return;
    }
    try {
      const ids = cart.map((row) => row.id).join(',');
      const results = await Promise.all([api(`/isp/api/shop/catalog?ids=${encodeURIComponent(ids)}`), api('/isp/api/shop/checkout-options')]);
      catalogProducts = results[0].products;
      options = results[1];
      settingsReady = Boolean(options.ready);
      const summary = renderCartItems(orderItems, cart, catalogProducts, { allowEdit: false });
      document.querySelector('#shopCheckoutSubtotal').textContent = money(summary.subtotal);
      document.querySelector('#shopCheckoutDelivery').textContent = moneyInput(options.delivery_fee_minor);
      document.querySelector('#shopCheckoutTotal').textContent = moneyInput(options.delivery_fee_minor === null ? null : summary.subtotal + Number(options.delivery_fee_minor));
      checkoutStockReady = summary.orderable && summary.missing === 0;
      if (!catalogProducts.length || summary.missing) {
        if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'A product in your cart is no longer available.'; gate.querySelector('span').innerHTML = 'Return to your <a href="/isp/shop/cart">cart</a> to remove it.'; }
      } else if (!checkoutStockReady) {
        if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'Stock confirmation is required.'; gate.querySelector('span').textContent = 'At least one item has unverified stock or is not available in the requested quantity. Orders are accepted only after an administrator confirms inventory.'; }
      } else if (!settingsReady) {
        if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'Checkout is not open yet.'; gate.querySelector('span').textContent = 'Delivery fee and covered areas must both be configured by the shop administrator first.'; }
      } else if (!options.payment_methods.length) {
        if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'Payment setup is still being completed.'; gate.querySelector('span').textContent = 'No payment method is enabled. Please contact the shop team.'; }
      } else if (gate) gate.hidden = true;
      updatePaymentMethods(options.payment_methods);
      const region = document.querySelector('#shopDeliveryRegion');
      const currentRegion = region?.value || '';
      if (region) {
        region.innerHTML = deliveryLocationOptions(options.delivery_regions, currentRegion);
        if (options.delivery_regions.includes(currentRegion)) region.value = currentRegion;
      }
      document.querySelector('#shopDeliveryFeeNote').textContent = options.delivery_fee_minor === null ? 'Delivery fee is not configured yet.' : `Delivery fee: ${money(options.delivery_fee_minor)}. Areas are available from the shop administrator settings.`;
    } catch (error) {
      if (gate) { gate.hidden = false; gate.querySelector('b').textContent = 'We could not refresh your cart.'; gate.querySelector('span').textContent = error.message; }
    }

    const regionSelect = form.querySelector('[name="delivery_region"]');
    function methodSelected() {
      const method = form.querySelector('input[name="payment_method"]:checked')?.value || '';
      const phoneWrap = document.querySelector('#shopPaymentPhoneWrap');
      if (phoneWrap) phoneWrap.hidden = !['mpesa_daraja', 'snapcashpay'].includes(method);
      const phone = form.querySelector('[name="payment_phone"]');
      if (phone) phone.required = ['mpesa_daraja', 'snapcashpay'].includes(method);
      placeButton.disabled = !settingsReady || !checkoutStockReady || !Boolean(method) || catalogProducts.length === 0 || !regionSelect?.value;
    }
    form.querySelectorAll('input[name="payment_method"]').forEach((radio) => radio.addEventListener('change', methodSelected));
    regionSelect?.addEventListener('change', methodSelected);
    methodSelected();

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      errorBox.hidden = true;
      const selectedMethod = form.querySelector('input[name="payment_method"]:checked')?.value || '';
      if (!settingsReady || !checkoutStockReady) {
        errorBox.textContent = 'Checkout is unavailable until delivery is configured and every item has confirmed stock.';
        errorBox.hidden = false;
        return;
      }
      if (!form.reportValidity()) return;
      placeButton.disabled = true;
      placeButton.textContent = 'Saving your order…';
      const values = new FormData(form);
      const payload = Object.fromEntries(values.entries());
      payload.items = cart.map((row) => ({ product_id: row.id, quantity: row.quantity }));
      try {
        const response = await api('/isp/api/shop/orders', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
        saveCart([]);
        if (response.payment?.mode === 'redirect' && response.payment.redirect_url) {
          const redirect = new URL(response.payment.redirect_url);
          const allowed = selectedMethod === 'paystack'
            ? redirect.protocol === 'https:' && (redirect.hostname === 'checkout.paystack.com' || redirect.hostname.endsWith('.paystack.com'))
            : selectedMethod === 'paypal' && redirect.protocol === 'https:' && (redirect.hostname === 'paypal.com' || redirect.hostname.endsWith('.paypal.com'));
          if (!allowed) throw new Error('The payment provider returned an unexpected checkout address. Your order was saved; use its secure order link to try again.');
          window.location.assign(redirect.href);
          return;
        }
        if (response.links?.order_url) {
          if (response.payment_error) sessionStorage.setItem('shop_payment_notice', response.payment_error);
          window.location.assign(response.links.order_url);
          return;
        }
        throw new Error('Your order was saved, but we could not open its order page. Check your confirmation email.');
      } catch (error) {
        errorBox.textContent = error.message || 'We could not place your order. Please review your details and try again.';
        errorBox.hidden = false;
        placeButton.disabled = false;
        placeButton.textContent = 'Place order';
      }
    });
  }

  function updatePaymentMethods(methods) {
    const container = document.querySelector('#shopPaymentOptions');
    if (!container || !Array.isArray(methods)) return;
    const current = container.querySelector('input:checked')?.value || '';
    if (!methods.length) {
      container.innerHTML = '<p class="shop-inline-help">No payment method is enabled yet. Contact the shop team.</p>';
      return;
    }
    const online = methods.filter((method) => method.code !== 'cash_on_delivery');
    const delivery = methods.filter((method) => method.code === 'cash_on_delivery');
    const render = (method) => {
      const help = method.code === 'cash_on_delivery' ? 'Pay when your delivery arrives.' : ['mpesa_daraja', 'snapcashpay'].includes(method.code) ? 'Pay now: a secure payment request will be sent to your phone.' : 'Pay now on the payment provider’s secure page.';
      return `<label class="shop-payment-option"><input type="radio" name="payment_method" value="${esc(method.code)}" required ${current === method.code ? 'checked' : ''}><span><strong>${esc(method.label)}</strong><small>${esc(help)}</small></span></label>`;
    };
    container.innerHTML = `${online.length ? `<p class="shop-payment-group-label">Pay now online</p>${online.map(render).join('')}` : ''}${delivery.length ? `<p class="shop-payment-group-label">Pay on delivery</p>${delivery.map(render).join('')}` : ''}`;
  }

  function paypalOrPaystackRedirect(method, url) {
    try {
      const redirect = new URL(url);
      if (redirect.protocol !== 'https:') return false;
      if (method === 'paystack') return redirect.hostname === 'checkout.paystack.com' || redirect.hostname.endsWith('.paystack.com');
      if (method === 'paypal') return redirect.hostname === 'paypal.com' || redirect.hostname.endsWith('.paypal.com');
    } catch (_) { return false; }
    return false;
  }

  function initializeOrderPage() {
    const page = document.querySelector('[data-shop-order-page]');
    if (!page) return;
    const notice = sessionStorage.getItem('shop_payment_notice');
    if (notice) {
      const live = document.querySelector('[data-order-live]');
      if (live) live.textContent = `${notice} Your order is saved below; check status before making another payment.`;
      sessionStorage.removeItem('shop_payment_notice');
    }
    const statusUrl = page.dataset.statusUrl;
    let retryUrl = page.dataset.retryUrl;
    const statusNode = document.querySelector('[data-order-status]');
    const paymentNodes = document.querySelectorAll('[data-payment-status]');
    const paymentText = document.querySelector('[data-payment-status-text]');
    const methodText = document.querySelector('[data-order-payment-method]');
    const live = document.querySelector('[data-order-live]');
    const receipt = document.querySelector('[data-receipt-link]');
    const retryForm = document.querySelector('[data-shop-retry-form]');
    let closed = false;
    async function refresh() {
      if (closed || !statusUrl) return;
      try {
        const result = await api(statusUrl);
        retryUrl = String(result.retry_url || '');
        const orderStatus = String(result.order_status || '').toUpperCase().replaceAll('_', ' ');
        const paymentStatus = String(result.payment_status || '').toUpperCase().replaceAll('_', ' ');
        if (statusNode) statusNode.textContent = orderStatus;
        paymentNodes.forEach((node) => { node.textContent = paymentStatus; });
        if (paymentText) paymentText.textContent = paymentStatus;
        if (methodText && result.payment_method) methodText.textContent = String(result.payment_method).toUpperCase().replaceAll('_', ' ');
        if (result.payment_status === 'paid') {
          if (live) live.textContent = 'Payment confirmed. Your Official Receipt PDF is ready below; a confirmation was also sent by email where possible.';
          if (receipt && result.receipt_url) { receipt.href = result.receipt_url; receipt.hidden = false; }
          if (retryForm) retryForm.hidden = true;
          closed = true;
          return;
        }
        if (result.order_status === 'cancelled') {
          if (live) live.textContent = 'This order has been cancelled. Contact the shop team if you believe this is incorrect.';
          if (retryForm) retryForm.hidden = true;
          closed = true;
          return;
        }
        if (result.payment_status === 'cash_on_delivery') {
          if (live) live.textContent = 'Your order is saved. Payment is due when it is delivered; the Official Receipt will be issued once payment has been recorded.';
          if (retryForm) retryForm.hidden = true;
        } else if (result.payment_status === 'processing') {
          if (live) live.textContent = 'The payment provider is processing your request. This page will check again automatically.';
          if (retryForm) retryForm.hidden = true;
        } else {
          if (live) live.textContent = result.payment_status === 'failed' ? 'The payment attempt was not confirmed. You can retry below, but first check that your provider did not complete the charge.' : 'Payment is pending. Wait for a provider update or request a new payment below.';
          if (retryForm) retryForm.hidden = !result.retry_url || !['pending', 'failed'].includes(result.payment_status);
        }
      } catch (_) {
        if (live) live.textContent = 'Your order is safe. We could not refresh the status right now; reload this page or use the order link from your email later.';
      }
      window.setTimeout(refresh, 5000);
    }
    refresh();
    if (retryForm) {
      retryForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const error = retryForm.querySelector('[data-retry-error]');
        const button = retryForm.querySelector('button[type="submit"]');
        error.hidden = true;
        button.disabled = true;
        button.textContent = 'Contacting payment provider…';
        const values = Object.fromEntries(new FormData(retryForm).entries());
        try {
          const result = await api(retryUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) });
          if (result.payment?.mode === 'redirect' && result.payment.redirect_url) {
            if (!paypalOrPaystackRedirect(values.payment_method, result.payment.redirect_url)) throw new Error('The payment provider returned an unexpected checkout address.');
            window.location.assign(result.payment.redirect_url);
            return;
          }
          if (live) live.textContent = result.payment?.message || 'A new payment request was sent. Wait for provider confirmation.';
          if (retryForm) retryForm.hidden = true;
          window.setTimeout(refresh, 800);
        } catch (failure) {
          error.textContent = failure.message || 'We could not start the payment. Please try again.';
          error.hidden = false;
          button.disabled = false;
          button.textContent = 'Retry payment';
        }
      });
    }
  }

  updateCartCounts();
  bindAddButtons();
  bindImageButtons();
  loadCartPage();
  loadCheckout();
  initializeOrderPage();
})();
