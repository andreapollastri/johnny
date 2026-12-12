/*
 * Passkeys without a build step: WebAuthn ceremonies against the Laravel passkey endpoints.
 *
 *   <button data-passkey-verify data-options="/passkeys/login/options" data-submit="/passkeys/login">
 *   <form data-passkey-register data-options="/user/passkeys/options" data-submit="/user/passkeys"> <input name="name"> </form>
 *
 * Errors are written into the element named by data-error (a CSS selector).
 */
(function () {
    'use strict';

    var supported = typeof window.PublicKeyCredential === 'function' && !!navigator.credentials;

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function request(url, method, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var message = (data && data.errors && Object.values(data.errors)[0] && Object.values(data.errors)[0][0]) || (data && data.message) || 'Something went wrong. Try again.';
                    throw new Error(message);
                }
                return data;
            });
        });
    }

    function fromBase64Url(value) {
        var base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        var padded = base64 + '==='.slice((base64.length + 3) % 4);
        var binary = atob(padded);
        var bytes = new Uint8Array(binary.length);
        for (var i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
        return bytes.buffer;
    }

    function toBase64Url(buffer) {
        var bytes = new Uint8Array(buffer);
        var binary = '';
        for (var i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function requestOptions(json) {
        if (PublicKeyCredential.parseRequestOptionsFromJSON) return PublicKeyCredential.parseRequestOptionsFromJSON(json);
        var options = Object.assign({}, json, { challenge: fromBase64Url(json.challenge) });
        options.allowCredentials = (json.allowCredentials || []).map(function (c) { return Object.assign({}, c, { id: fromBase64Url(c.id) }); });
        return options;
    }

    function creationOptions(json) {
        if (PublicKeyCredential.parseCreationOptionsFromJSON) return PublicKeyCredential.parseCreationOptionsFromJSON(json);
        var options = Object.assign({}, json, { challenge: fromBase64Url(json.challenge) });
        options.user = Object.assign({}, json.user, { id: fromBase64Url(json.user.id) });
        options.excludeCredentials = (json.excludeCredentials || []).map(function (c) { return Object.assign({}, c, { id: fromBase64Url(c.id) }); });
        return options;
    }

    function credentialJson(credential) {
        if (typeof credential.toJSON === 'function') return credential.toJSON();
        var response = credential.response;
        var out = { id: credential.id, rawId: toBase64Url(credential.rawId), type: credential.type, clientExtensionResults: credential.getClientExtensionResults ? credential.getClientExtensionResults() : {}, response: { clientDataJSON: toBase64Url(response.clientDataJSON) } };
        if (response.authenticatorData) out.response.authenticatorData = toBase64Url(response.authenticatorData);
        if (response.signature) out.response.signature = toBase64Url(response.signature);
        if (response.userHandle) out.response.userHandle = toBase64Url(response.userHandle);
        if (response.attestationObject) out.response.attestationObject = toBase64Url(response.attestationObject);
        if (response.getTransports) out.response.transports = response.getTransports();
        if (credential.authenticatorAttachment) out.authenticatorAttachment = credential.authenticatorAttachment;
        return out;
    }

    function verify(optionsUrl, submitUrl, extra) {
        return request(optionsUrl, 'GET').then(function (data) {
            return navigator.credentials.get({ publicKey: requestOptions(data.options) });
        }).then(function (credential) {
            return request(submitUrl, 'POST', Object.assign({ credential: credentialJson(credential) }, extra || {}));
        });
    }

    function register(optionsUrl, submitUrl, name) {
        return request(optionsUrl, 'GET').then(function (data) {
            return navigator.credentials.create({ publicKey: creationOptions(data.options) });
        }).then(function (credential) {
            return request(submitUrl, 'POST', { name: name, credential: credentialJson(credential) });
        });
    }

    function explain(error) {
        if (error && error.name === 'NotAllowedError') return 'The passkey was not used: the request was cancelled or timed out.';
        if (error && error.name === 'InvalidStateError') return 'This device already holds a passkey for this account.';
        return (error && error.message) || 'Something went wrong. Try again.';
    }

    function showError(element, message) {
        var target = element.getAttribute('data-error') ? document.querySelector(element.getAttribute('data-error')) : null;
        if (target) { target.textContent = message; target.hidden = false; } else if (window.Johnny && Johnny.toast) { Johnny.toast(message, true); }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-passkey-only]').forEach(function (element) { element.hidden = !supported; });
        document.querySelectorAll('[data-passkey-unsupported]').forEach(function (element) { element.hidden = supported; });

        document.querySelectorAll('[data-passkey-verify]').forEach(function (button) {
            button.addEventListener('click', function () {
                button.disabled = true;
                var remember = document.querySelector('input[name="remember"]');
                verify(button.getAttribute('data-options'), button.getAttribute('data-submit'), { remember: !!(remember && remember.checked) })
                    .then(function (data) { window.location.assign((data && data.redirect) || '/'); })
                    .catch(function (error) { showError(button, explain(error)); button.disabled = false; });
            });
        });

        document.querySelectorAll('form[data-passkey-register]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var input = form.querySelector('input[name="name"]');
                var submit = form.querySelector('[type="submit"]');
                if (submit) submit.disabled = true;
                register(form.getAttribute('data-options'), form.getAttribute('data-submit'), (input && input.value.trim()) || 'Passkey')
                    .then(function () { window.location.reload(); })
                    .catch(function (error) { showError(form, explain(error)); if (submit) submit.disabled = false; });
            });
        });
    });

    window.Passkeys = { supported: supported, verify: verify, register: register };
})();
