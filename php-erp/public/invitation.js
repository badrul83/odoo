(() => {
    'use strict';
    const root = document.getElementById('invitation-card');
    const basePath = document.querySelector('meta[name="erp-base-path"]')?.content || '';
    const appUrl = (url) => url.startsWith('/') && !url.startsWith('//') ? `${basePath}${url}` : url;
    const token = location.hash.match(/^#([a-f0-9]{64})$/i)?.[1]?.toLowerCase() || '';
    let csrf = '';
    let invitation = null;
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    async function request(url, options = {}) {
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        if (options.body !== undefined) {
            headers.set('Content-Type', 'application/json');
            headers.set('X-CSRF-Token', csrf);
        }
        const response = await fetch(appUrl(url), {...options, headers, credentials: 'same-origin', cache: 'no-store'});
        const payload = await response.json().catch(() => null);
        if (payload?.csrf_token) csrf = payload.csrf_token;
        if (!response.ok || !payload?.ok) throw new Error(payload?.error || `Request failed (${response.status}).`);
        return payload;
    }

    function renderError(message) {
        root.innerHTML = `<div class="invitation-brand"><span class="invitation-mark" aria-hidden="true">ERP</span><span>Account invitation</span></div><div class="invitation-body"><h1>Invitation unavailable</h1><div class="invitation-error" role="alert">${esc(message)}</div><p>Ask your administrator to create a new invitation link if this one has expired or was already used.</p></div>`;
    }

    function renderForm() {
        root.innerHTML = `<div class="invitation-brand"><span class="invitation-mark" aria-hidden="true">ERP</span><span>Account invitation</span></div><form id="invitation-form" class="invitation-body"><h1>Confirm your account</h1><p>Hello ${esc(invitation.name)}. Use this invitation to set a password for <strong>${esc(invitation.email)}</strong>.</p><label>New Password<input name="new_password" type="password" autocomplete="new-password" minlength="12" maxlength="4096" required></label><label>Confirm Password<input name="confirm_password" type="password" autocomplete="new-password" minlength="12" maxlength="4096" required></label><p>Use at least 12 characters. This link can be used once and expires in 7 days.</p><div class="invitation-error" id="invitation-error" role="alert"></div><button class="invitation-button" type="submit">Confirm Account</button></form>`;
        document.getElementById('invitation-form').addEventListener('submit', acceptInvitation);
    }

    async function acceptInvitation(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (!form.reportValidity()) return;
        const button = form.querySelector('button[type="submit"]');
        const errorNode = document.getElementById('invitation-error');
        errorNode.textContent = '';
        button.disabled = true;
        button.textContent = 'Confirming…';
        try {
            await request('/api/v1/public/invitations/accept', {method: 'POST', body: JSON.stringify({token, new_password: form.elements.new_password.value, confirm_password: form.elements.confirm_password.value})});
            root.innerHTML = `<div class="invitation-brand"><span class="invitation-mark" aria-hidden="true">ERP</span><span>Account invitation</span></div><div class="invitation-body"><h1>Account confirmed</h1><div class="invitation-success" role="status">Your account is confirmed. You can now sign in with ${esc(invitation.email)} and the password you just set.</div><a href="${esc(appUrl('/'))}">Go to sign in</a></div>`;
        } catch (error) {
            errorNode.textContent = error.message;
            button.disabled = false;
            button.textContent = 'Confirm Account';
        }
    }

    async function initialize() {
        if (!token) {
            renderError('The invitation link is incomplete. Open the full link shared by your administrator.');
            return;
        }
        try {
            await request('/api/v1/auth/session');
            const result = await request('/api/v1/public/invitations/preview', {method: 'POST', body: JSON.stringify({token})});
            invitation = result.invitation;
            renderForm();
        } catch (error) {
            renderError(error.message);
        }
    }

    initialize();
})();
