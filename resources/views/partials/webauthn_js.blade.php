{{-- Outils WebAuthn : conversions base64url ↔ ArrayBuffer et appel JSON avec jeton CSRF. --}}
<script>
window.ScoresWebAuthn = (() => {
    const toBuffer = (value) => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        const binary = atob(base64 + '='.repeat((4 - base64.length % 4) % 4));
        return Uint8Array.from(binary, (c) => c.charCodeAt(0)).buffer;
    };
    const fromBuffer = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    const post = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify(body || {}),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success === false) {
            throw new Error(data.message || 'Opération impossible.');
        }
        return data;
    };
    const supported = () => !!(window.PublicKeyCredential && navigator.credentials);
    const message = (error) => error && error.name === 'NotAllowedError'
        ? 'Opération annulée ou délai dépassé.' : (error && error.message) || 'Opération impossible.';

    async function register(optionsUrl, saveUrl, name) {
        const { publicKey } = await post(optionsUrl);
        publicKey.challenge = toBuffer(publicKey.challenge);
        publicKey.user.id = toBuffer(publicKey.user.id);
        (publicKey.excludeCredentials || []).forEach((c) => { c.id = toBuffer(c.id); });
        const credential = await navigator.credentials.create({ publicKey });
        return post(saveUrl, {
            name,
            clientDataJSON: fromBuffer(credential.response.clientDataJSON),
            attestationObject: fromBuffer(credential.response.attestationObject),
        });
    }

    async function authenticate(optionsUrl, verifyUrl) {
        const { publicKey } = await post(optionsUrl);
        publicKey.challenge = toBuffer(publicKey.challenge);
        (publicKey.allowCredentials || []).forEach((c) => { c.id = toBuffer(c.id); });
        const assertion = await navigator.credentials.get({ publicKey });
        return post(verifyUrl, {
            id: fromBuffer(assertion.rawId),
            clientDataJSON: fromBuffer(assertion.response.clientDataJSON),
            authenticatorData: fromBuffer(assertion.response.authenticatorData),
            signature: fromBuffer(assertion.response.signature),
        });
    }

    return { register, authenticate, supported, message };
})();
</script>
