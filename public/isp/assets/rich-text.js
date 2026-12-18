/* RemitOva consoles and forms — TinyMCE 6.8.3 (Community Edition, MIT licence, no API key) on every text area.
   The editor is fetched from jsDelivr on demand and checked against the npm release hash, so a page without a text
   area downloads nothing and every text box keeps working as a plain text box when the CDN cannot be reached.

   Every <textarea> is picked up automatically, including the ones the console builds at run time. The mode comes
   from the element:
     data-rich="plain"  editor in plain-text mode (the default): the saved value stays plain text, line breaks
                        included, so SMS bodies, plain-text e-mail, notes, reasons and templates are unchanged
     data-rich="on"     full editor; the saved value is HTML (knowledge-base articles, walled-garden pages,
                        the portal splash)
     data-rich="off"    keep the plain text box: code, secrets, JSON, CSS, IP / phone lists, "one per line" values
   Script attribute data-rich-text="lazy" (public forms) loads the editor only when a visitor uses a text box.

   window.NetBillRichText = { version, cdn, refresh(), sync(), set(el, value), mode(el) } */
(function () {
  'use strict';
  var VERSION = '6.8.3';
  var CDN = 'https://cdn.jsdelivr.net/npm/tinymce@' + VERSION;
  var INTEGRITY = 'sha384-1Miaw0hyo/w0cd9ZHUnc7Z8ACgtO+lphAEziGNW4z2C1h3nJfMVVEWA5MI031P+X';   // npm tinymce@6.8.3/tinymce.min.js
  var tag = document.currentScript;
  var lazy = !!(tag && tag.getAttribute('data-rich-text') === 'lazy');
  var pending = null, timer = null, watching = false, armed = false, wanted = false, seq = 0;

  function smoke() { try { return sessionStorage.getItem('netbill_console_smoke') === '1'; } catch (e) { return false; } }
  function escapeHtml(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function asHtml(text) { return escapeHtml(text).replace(/\r?\n/g, '<br>'); }
  function mode(el) { var m = el.getAttribute('data-rich'); return m === 'off' || m === 'on' ? m : 'plain'; }
  function insideEditor(node) {
    if (!node || node.nodeType !== 1) { return false; }
    return node.classList.contains('tox') || node.classList.contains('tox-tinymce') || !!(node.closest && node.closest('.tox'));
  }
  function hasArea(node) {
    return !!node && node.nodeType === 1 && !insideEditor(node) && (node.tagName === 'TEXTAREA' || !!(node.querySelector && node.querySelector('textarea')));
  }
  function eligible(el) {
    if (!el || el.tagName !== 'TEXTAREA' || el.readOnly || el.disabled) { return false; }
    if (el.classList.contains('tox-textarea') || (el.closest && el.closest('.tox'))) { return false; }   // TinyMCE's own dialogs
    if (el.closest && el.closest('dialog:not([open])')) { return false; }                                    // wait until the dialog opens
    return mode(el) !== 'off';
  }

  /** The text a plain-text editor holds: text nodes, <br> for a line break, a new line for every block element. */
  function toText(body) {
    var lines = [''], last = 'start';
    var block = /^(P|DIV|LI|H[1-6]|BLOCKQUOTE|PRE|TR|TD|TH|UL|OL|TABLE|SECTION|ARTICLE|HR)$/;
    var walk = function (node) {
      for (var c = node.firstChild; c; c = c.nextSibling) {
        if (c.nodeType === 3) { lines[lines.length - 1] += c.nodeValue.replace(/\u00a0/g, ' '); last = 'text'; continue; }
        if (c.nodeType !== 1) { continue; }
        if (c.nodeName === 'BR') { if (!c.hasAttribute('data-mce-bogus')) { lines.push(''); last = 'br'; } continue; }
        if (c.hasAttribute('data-mce-bogus') || c.nodeName === 'SCRIPT' || c.nodeName === 'STYLE') { continue; }
        if (block.test(c.nodeName)) {
          if (lines[lines.length - 1] !== '') { lines.push(''); }
          walk(c);
          lines.push('');                                   // whatever follows a block starts on a new line
          last = 'block';
        } else { walk(c); }
      }
    };
    walk(body);
    if (last === 'block' && lines[lines.length - 1] === '') { lines.pop(); }   // a block never ends with an extra empty line
    return lines.join('\n');
  }

  /** Every editor on the page (TinyMCE 6 keeps the list private: tinymce.get() returns a copy). */
  function all() {
    var t = window.tinymce;
    if (!t || typeof t.get !== 'function') { return []; }
    try { return t.get() || []; } catch (e) { return []; }
  }

  /** Once an editor is running the browser can no longer show its own message for the hidden text area, so the
      loader checks required / minlength itself (see firstInvalid) and keeps the rules as data attributes. */
  function takeOver(el) {
    if (el.hasAttribute('data-rich-checked')) { return; }
    el.setAttribute('data-rich-checked', '1');
    if (el.required) { el.setAttribute('data-rich-required', '1'); el.removeAttribute('required'); }
    if (el.minLength > 0) { el.setAttribute('data-rich-minlength', String(el.minLength)); el.removeAttribute('minlength'); }
  }

  function base() {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
      base_url: CDN,
      suffix: '.min',
      // The hidden text area has no width of its own, and console labels are flex rows: the editor always fills its container.
      width: '100%',
      menubar: false,
      toolbar_mode: 'wrap',
      branding: false,
      skin: dark ? 'oxide-dark' : 'oxide',
      content_css: dark ? 'dark' : 'default',
      statusbar: true,
      resize: true,
      contextmenu: false
    };
  }
  function bind(editor, flush) {
    editor.netbillSync = flush;
    editor.on('change input keyup undo redo PostPaste', flush);
  }
  function richConfig(el) {
    return Object.assign(base(), {
      target: el,
      height: 260,
      plugins: 'lists link table code wordcount',
      toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link table | removeformat | code',
      invalid_elements: 'script',
      convert_urls: false,
      relative_urls: false,
      content_style: 'body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6}',
      init_instance_callback: function (ed) { takeOver(el); },
      setup: function (editor) { bind(editor, function () { editor.save(); }); }
    });
  }
  function plainConfig(el) {
    var text = el.value == null ? '' : String(el.value), max = el.maxLength > 0 ? el.maxLength : 0, last = text, editor = null;
    var flush = function () {
      if (!editor || !editor.initialized || editor.removed) { return; }
      var now = toText(editor.getBody());
      if (max > 0 && now.length > max && last.length <= max) {
        // The text box used to stop typing at maxlength: put back what fitted and say so.
        editor.setContent(asHtml(last));
        editor.undoManager.clear();
        editor.selection.select(editor.getBody(), true);
        editor.selection.collapse(false);
        now = last;
        editor.notificationManager.open({ text: 'This field takes at most ' + max + ' characters.', type: 'warning', timeout: 2500 });
      } else { last = now; }
      if (el.value !== now) { el.value = now; }
    };
    return Object.assign(base(), {
      target: el,
      height: 170,
      plugins: 'searchreplace fullscreen wordcount',
      toolbar: 'undo redo | searchreplace | fullscreen',
      elementpath: false,
      // No block elements and no HTML on submit: the text area always holds the text the operator typed.
      forced_root_block: false,
      newline_behavior: 'linebreak',
      entity_encoding: 'raw',
      paste_as_text: true,
      add_form_submit_trigger: false,
      init_instance_callback: function (ed) {
        takeOver(el);
        ed.setContent(asHtml(text));
        ed.undoManager.clear();
        ed.setDirty(false);
        if (document.activeElement === el) { ed.focus(); }
      },
      setup: function (ed) {
        editor = ed;
        bind(ed, flush);
        ed.save = flush;                                         // TinyMCE's own save / unload / remove paths stay plain text
        ed.netbillSet = function (v) {                           // a value loaded from code is not an over-long edit
          last = v;
          ed.setContent(asHtml(v));
          ed.undoManager.clear();
          ed.setDirty(false);
          flush();
        };
      }
    });
  }

  /** Write every editor's content back into its text area (called before any submit or button click). */
  function sync() {
    all().forEach(function (editor) {
      try { if (typeof editor.netbillSync === 'function') { editor.netbillSync(); } else if (editor.initialized) { editor.save(); } } catch (e) { /* keep the last value */ }
    });
  }
  /** Drop editors whose text area was removed from the page (the console re-renders lists and dialogs). */
  function purge() {
    all().forEach(function (editor) {
      var el = editor.getElement && editor.getElement();
      if (el && !document.contains(el)) { try { editor.remove(); } catch (e) { /* already gone */ } }
    });
  }
  /** Start editors for every text area that does not have one yet. */
  function start() {
    var t = window.tinymce;
    if (!t || !t.init) { return 0; }
    purge();
    var list = Array.prototype.filter.call(document.querySelectorAll('textarea'), eligible);
    list.forEach(function (el) {
      if (!el.id) { el.id = 'rt_' + (++seq) + '_' + Math.random().toString(36).slice(2, 7); }
      if (t.get(el.id)) { return; }
      try { t.init(mode(el) === 'on' ? richConfig(el) : plainConfig(el)); } catch (e) { /* stays a text box */ }
    });
    return list.length;
  }
  /** Make sure the editors are running: load TinyMCE first when it is not there yet. */
  function refresh() {
    if (window.tinymce) { start(); return; }
    if (lazy && !wanted) { return; }
    if (!document.querySelector('textarea')) { return; }
    load().then(start).catch(warn);
  }
  function load() {
    if (pending) { return pending; }
    pending = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = CDN + '/tinymce.min.js';
      s.async = true;
      s.crossOrigin = 'anonymous';
      s.integrity = INTEGRITY;
      s.referrerPolicy = 'no-referrer';
      s.onload = function () { if (window.tinymce) { resolve(window.tinymce); } else { pending = null; reject(new Error('tinymce missing')); } };
      s.onerror = function () { pending = null; reject(new Error('tinymce could not be loaded')); };
      (document.head || document.documentElement).appendChild(s);
    });
    return pending;
  }
  function warn() {
    if (window.console && console.warn) { console.warn('TinyMCE ' + VERSION + ' was not loaded from jsDelivr; text areas stay plain.'); }
  }
  /** The first editor of this form whose text area is required (or has a minimum length) and is still empty. */
  function firstInvalid(form) {
    var found = null;
    all().forEach(function (editor) {
      if (found || !editor.initialized || editor.removed) { return; }
      var el = editor.getElement && editor.getElement();
      if (!el || !document.contains(el) || (form && el.form !== form)) { return; }
      var need = el.getAttribute('data-rich-required') === '1', min = parseInt(el.getAttribute('data-rich-minlength') || '0', 10) || 0;
      if (!need && !min) { return; }
      var v = mode(el) === 'on' ? el.value.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() : (el.value || '').trim();
      if (v === '') { if (need) { found = { editor: editor, message: 'Please fill in this field.' }; } }
      else if (min && v.length < min) { found = { editor: editor, message: 'Please enter at least ' + min + ' characters.' }; }
    });
    return found;
  }
  function guard(e) {
    sync();
    var bad = firstInvalid(e.target && e.target.tagName === 'FORM' ? e.target : null);
    if (!bad) { return; }
    e.preventDefault();
    e.stopPropagation();
    try { bad.editor.focus(); bad.editor.notificationManager.open({ text: bad.message, type: 'warning', timeout: 4000 }); } catch (x) { /* nothing else to do */ }
  }
  function rebuild() {
    if (!window.tinymce) { return; }
    sync();
    all().forEach(function (editor) { try { editor.remove(); } catch (e) { /* already gone */ } });
    start();
  }
  /** Set a text area's value from code and show it in its editor (dialogs that load a record into a form). */
  function set(el, value) {
    if (!el) { return; }
    var v = value == null ? '' : String(value), t = window.tinymce, editor = t && el.id ? t.get(el.id) : null;
    el.value = v;
    if (!editor || !editor.initialized) { return; }
    try {
      if (typeof editor.netbillSet === 'function') { editor.netbillSet(v); return; }
      editor.setContent(v);
      editor.undoManager.clear();
      editor.setDirty(false);
      if (typeof editor.netbillSync === 'function') { editor.netbillSync(); }
    } catch (e) { /* the text area already holds the value */ }
  }
  function watch() {
    if (watching) { return; }
    watching = true;
    try {
      new MutationObserver(function (records) {
        var relevant = records.some(function (r) {
          if (insideEditor(r.target)) { return false; }
          return Array.prototype.some.call(r.addedNodes, hasArea) || Array.prototype.some.call(r.removedNodes, hasArea);
        });
        if (!relevant || timer) { return; }
        timer = setTimeout(function () { timer = null; refresh(); }, 30);
      }).observe(document.documentElement, { childList: true, subtree: true });
    } catch (e) { /* no observer: the text areas present at load still get their editor */ }
    try {
      new MutationObserver(rebuild).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    } catch (e) { /* the editor keeps the skin it started with */ }
    // A form reset puts the text areas back to their original value: show that value in the editors.
    document.addEventListener('reset', function (e) {
      var form = e.target;
      setTimeout(function () {
        all().forEach(function (editor) {
          var el = editor.getElement && editor.getElement();
          if (el && el.form === form && editor.initialized && !editor.removed) { set(el, el.value); }
        });
      }, 0);
    }, true);
    // Every form submit and button click may read the text areas: flush the editors first.
    document.addEventListener('submit', guard, true);
    document.addEventListener('click', sync, true);
    document.addEventListener('toggle', function () { setTimeout(refresh, 0); }, true);
  }
  function arm() {
    if (armed) { return; }
    armed = true;
    var types = ['pointerdown', 'touchstart', 'focusin', 'keydown'];
    var handler = function (e) {
      var t = e.target;
      if (!t || t.nodeType !== 1) { return; }
      var el = t.tagName === 'TEXTAREA' ? t : (t.closest('label') && t.closest('label').querySelector('textarea'));
      if (!el || !eligible(el)) { return; }
      types.forEach(function (type) { document.removeEventListener(type, handler, true); });
      wanted = true;
      refresh();
    };
    types.forEach(function (type) { document.addEventListener(type, handler, true); });
  }
  function boot() {
    if (smoke()) { return; }
    watch();
    if (lazy) { arm(); return; }
    refresh();
  }

  window.NetBillRichText = { version: VERSION, cdn: CDN, refresh: refresh, sync: sync, set: set, mode: mode };
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
