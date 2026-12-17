/* Main administrator service settings. Credentials are write-only. */
(function () {
  'use strict';
  const api = () => CRUD.api('/isp/api/admin');
  const esc = (x) => CRUD.esc(x);
  const checked = (v) => v ? ' checked' : '';
  const input = (name, label, value, type = 'text') => '<label class="field">' + esc(label) + '<input name="' + esc(name) + '" type="' + type + '" value="' + esc(value || '') + '" autocomplete="off"></label>';
  const send = (path, method, body) => api()(path, {method, body: JSON.stringify(body)});
  const error = (host, e, retry) => { host.textContent = ''; const p = document.createElement('p'); p.setAttribute('role','alert'); p.textContent = e.message; const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Retry'; b.addEventListener('click', retry); host.append(p, b); };
  async function mail() {
    const host = document.querySelector('#adminMailSettings'); if (!host) return; host.dataset.settingsStarted = '1';
    try {
      const j = await api()('/mail-settings'), s = j.settings;
      host.innerHTML = '<p>Currently using: <strong>' + esc(j.in_use === 'console' ? 'dashboard settings' : 'server environment settings') + '</strong>. For Hostinger use smtp.hostinger.com, port 465 with implicit TLS, or port 587 with automatic STARTTLS.</p><form id="mailConfig"><label><input type="checkbox" name="enabled"' + checked(s.enabled) + '> Use these settings instead of the server environment</label><div class="form-row"><label class="field">Transport<select name="mailer">' + Object.entries(j.mailers).map(([k,v]) => '<option value="' + esc(k) + '"' + (s.mailer === k ? ' selected' : '') + '>' + esc(v) + '</option>').join('') + '</select></label>' + input('host','SMTP host',s.host) + input('port','Port',s.port,'number') + '<label class="field">Encryption<select name="scheme">' + Object.entries(j.schemes).map(([k,v]) => '<option value="' + esc(k) + '"' + (s.scheme === k ? ' selected' : '') + '>' + esc(v) + '</option>').join('') + '</select></label>' + input('username','Username',s.username) + input('password',s.password_set ? 'Password (stored; blank keeps it)' : 'Password','', 'password') + input('from_address','From e-mail',s.from_address,'email') + input('from_name','From name',s.from_name) + input('ehlo_domain','EHLO domain (optional)',s.ehlo_domain) + '</div><label><input type="checkbox" name="clear_password"> Remove stored password</label><p><button type="submit">Save mail settings</button></p></form><form id="mailTest">' + input('to','Send a test e-mail to','','email') + '<button type="submit">Send test</button></form><p class="small">Last test: ' + esc(s.last_test_result || 'Not tested') + '</p><p id="mailResult" role="status"></p>';
      const f = host.querySelector('#mailConfig'), result = host.querySelector('#mailResult');
      f.onsubmit = async (e) => { e.preventDefault(); const d = Object.fromEntries(new FormData(f)); d.enabled = f.elements.enabled.checked; d.clear_password = f.elements.clear_password.checked; d.port = d.port || null; d.scheme = d.scheme || null; try { await send('/mail-settings','PUT',d); await mail(); host.querySelector('#mailResult').textContent = 'Saved. Send a test to verify delivery.'; } catch (err) { result.textContent = err.message; } };
      host.querySelector('#mailTest').onsubmit = async (e) => { e.preventDefault(); result.textContent = 'Sending…'; try { const r = await send('/mail-settings/test','POST',{to:e.target.elements.to.value}); result.textContent = r.mailer === 'log' ? 'The message was logged, not delivered. Select a sending transport.' : r.result; } catch(err) { result.textContent = err.message; } };
    } catch (e) { error(host,e,mail); }
  }
  async function emailPreview() {
    const host = document.querySelector('#brandedEmailPreview');
    if (!host) return;
    const form = host.querySelector('#brandedEmailPreviewForm');
    const frame = host.querySelector('#brandedEmailPreviewFrame');
    const status = host.querySelector('#brandedEmailPreviewStatus');
    const button = host.querySelector('#brandedEmailPreviewRefresh');
    if (!form || !frame || !status || !button) return;

    async function refresh() {
      const recipient = String(form.elements.recipient.value || '').trim();
      const query = recipient ? '?recipient=' + encodeURIComponent(recipient) : '';
      button.disabled = true;
      form.setAttribute('aria-busy', 'true');
      status.textContent = 'Loading the saved email design…';
      try {
        const response = await api()('/email-template/preview' + query);
        if (typeof response.html !== 'string' || !response.html.includes('data-remitova-email-layout="1"')) {
          throw new Error('The preview did not return the shared email template.');
        }
        frame.srcdoc = response.html;
        status.textContent = 'Preview refreshed from the current saved settings.';
      } catch (e) {
        status.textContent = 'Preview could not be loaded: ' + e.message;
      } finally {
        button.disabled = false;
        form.removeAttribute('aria-busy');
      }
    }

    if (!host.dataset.previewBound) {
      host.dataset.previewBound = '1';
      form.addEventListener('submit', (event) => { event.preventDefault(); refresh(); });
    }
    if (!host.dataset.previewStarted) {
      host.dataset.previewStarted = '1';
      await refresh();
    }
  }

  async function providers() {
    const host = document.querySelector('#adminAiProviders'); if (!host) return; host.dataset.settingsStarted = '1';
    try {
      const j = await api()('/ai-providers');
      host.innerHTML = (j.providers || []).map(p => '<form class="gateway-card" data-provider="' + esc(p.provider) + '"><h3>' + esc(p.label) + ' — ' + (p.enabled ? 'enabled' : 'off') + '</h3><p>' + esc(p.where) + '</p><p class="small">Suggested models: ' + esc((p.models || []).join(', ')) + '</p><div class="form-row">' + input('model','Model',p.model) + input('api_key',p.key_set ? 'API key (stored; blank keeps it)' : 'API key','','password') + input('base_url','Base URL (OpenAI-compatible only)',p.base_url,'url') + input('priority','Priority',p.priority,'number') + '</div><label><input type="checkbox" name="enabled"' + checked(p.enabled) + '> Enable provider</label> <label><input type="checkbox" name="clear_key"> Remove stored key</label><p><button type="submit">Save</button> <button type="button" data-test>Test saved key</button></p><p class="small">Last test: ' + esc(p.last_test_result || 'Not tested') + '</p><p data-result role="status"></p></form>').join('');
      host.querySelectorAll('form[data-provider]').forEach(f => {
        const result = f.querySelector('[data-result]'), path = '/ai-providers/' + encodeURIComponent(f.dataset.provider);
        f.onsubmit = async e => { e.preventDefault(); const d = Object.fromEntries(new FormData(f)); d.enabled = f.elements.enabled.checked; d.clear_key = f.elements.clear_key.checked; d.priority = Number(d.priority || 100); try { await send(path,'PUT',d); await providers(); } catch (err) { result.textContent = err.message; } };
        f.querySelector('[data-test]').onclick = async () => { result.textContent = 'Testing saved configuration…'; try { const r = await send(path + '/test','POST',{}); result.textContent = r.result; } catch(err) { result.textContent = err.message; } };
      });
    } catch(e) { error(host,e,providers); }
  }
  async function assistant() {
    const host = document.querySelector('#adminAssistantSettings'); if (!host) return; host.dataset.settingsStarted = '1';
    try {
      const j = await api()('/assistant'), s = j.settings;
      host.innerHTML = '<p>Guide sections: ' + Number(j.guide.sections) + '. AI provider: ' + (j.ai.active ? 'active' : 'not configured') + '.</p><form id="assistantConfig"><label><input type="checkbox" name="enabled"' + checked(s.enabled) + '> Enable reseller assistant</label><br><label><input type="checkbox" name="allow_provider"' + checked(s.allow_provider) + '> Allow active AI provider to answer from the guide</label><div class="form-row">' + input('greeting','Greeting',s.greeting) + '</div><label class="field">Guide (Markdown; use ## for each section)<textarea name="guide_override" rows="24" maxlength="200000" data-rich="off"></textarea></label><p class="small">Save an empty guide to restore the built-in guide. Template placeholders for brand and site can be retained.</p><label class="field">Additional notes<textarea name="extra_guide" rows="6" maxlength="20000" data-rich="off"></textarea></label><p><button type="submit">Save assistant settings</button> <button type="button" data-default>Load built-in guide</button></p></form><form id="assistantTest"><label class="field">Test question<input name="question" required minlength="3" maxlength="1000"></label><button>Ask</button></form><pre data-answer style="white-space:pre-wrap"></pre><p data-result role="status"></p>';
      const f = host.querySelector('#assistantConfig'), result = host.querySelector('[data-result]');
      f.elements.guide_override.value = s.guide_override || j.default_guide; f.elements.extra_guide.value = s.extra_guide || '';
      f.querySelector('[data-default]').onclick = () => { f.elements.guide_override.value = j.default_guide; };
      f.onsubmit = async e => { e.preventDefault(); const d = Object.fromEntries(new FormData(f)); d.enabled = f.elements.enabled.checked; d.allow_provider = f.elements.allow_provider.checked; try { await send('/assistant','PUT',d); result.textContent = 'Saved.'; } catch(err) { result.textContent = err.message; } };
      host.querySelector('#assistantTest').onsubmit = async e => { e.preventDefault(); const out = host.querySelector('[data-answer]'); out.textContent = 'Looking in the guide…'; try { const r = await send('/assistant/ask','POST',{question:e.target.elements.question.value}); out.textContent = r.answer + '\n\nSource: ' + r.source; } catch(err) { out.textContent = err.message; } };
    } catch(e) { error(host,e,assistant); }
  }
  window.ConsoleSettings = {mail, providers, assistant, emailPreview};
  // Backstop initial deep links and navigation when an older console-ops script is cached.
  // Give the normal section loader the first opportunity; never duplicate an in-flight request.
  function ensureSettingsStarted() {
    const sections = {'mail-settings':['#adminMailSettings',mail], 'ai-providers':['#adminAiProviders',providers], 'assistant-settings':['#adminAssistantSettings',assistant]};
    const section = (location.hash || '').slice(1), entry = sections[section];
    if (!entry) return;
    const host = document.querySelector(entry[0]);
    if (host && !host.dataset.settingsStarted) entry[1]();
  }
  function deferEnsure() { setTimeout(ensureSettingsStarted, 0); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', deferEnsure);
  else deferEnsure();
  window.addEventListener('hashchange', deferEnsure);
}());
