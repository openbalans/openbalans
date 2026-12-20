// Around a form with a hidden field "answer". Asks the server for a challenge, lets the passkey sign it, and sends the form.
const toBytes = (text) => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (character) => character.charCodeAt(0));
const toText = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

// By hand, because PublicKeyCredential.toJSON() is missing in browsers and password managers that people still use.
const toJson = ({ id, rawId, type, response }) => JSON.stringify({
    id,
    rawId: toText(rawId),
    type,
    response: {
        clientDataJSON: toText(response.clientDataJSON),
        authenticatorData: toText(response.authenticatorData),
        signature: toText(response.signature),
        userHandle: response.userHandle ? toText(response.userHandle) : null,
    },
});

class Passkey extends HTMLElement {
    #listeners;

    #isBusy = false;

    connectedCallback() {
        this.#listeners = new AbortController();
        const { signal } = this.#listeners;

        this.addEventListener('submit', (event) => this.#submit(event), { signal, capture: true });
        this.addEventListener('htmx:finally:request', () => this.#reset(), { signal });
        // A new page after 419, because the session has ended. The answer with 422 has its own alert.
        this.addEventListener('htmx:response:error', ({ detail }) => {
            const { status } = detail.ctx.response;
            if (status === 419) location.reload();
            else if (status !== 422) this.#fail();
        }, { signal });
        this.addEventListener('htmx:error', () => this.#fail(), { signal });
    }

    disconnectedCallback() {
        this.#listeners.abort();
    }

    async #submit(event) {
        const { target: form } = event;
        const answer = this.querySelector('input[name=answer]');
        if (answer.value) return;

        event.preventDefault();
        event.stopPropagation();
        if (this.#isBusy) return;

        this.#isBusy = true;
        // Or a second failure would change nothing on the screen, and a screen reader would say nothing.
        this.querySelectorAll('[role=alert]').forEach((alert) => { alert.hidden = true; });

        try {
            answer.value = toJson(await this.#ask());
            form.requestSubmit();
        } catch {
            // Cancelled, no passkey on this device, or no connection: browsers do not say which.
            this.#reset();
            this.#fail();
        }
    }

    async #ask() {
        const response = await fetch(this.getAttribute('challenge'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        });

        if (response.status === 419) location.reload();
        if (!response.ok) throw new Error(`No challenge: ${response.status}`);

        const options = await response.json();

        return navigator.credentials.get({ publicKey: { ...options, allowCredentials: [], challenge: toBytes(options.challenge) } });
    }

    #fail() {
        this.querySelector('[data-failure]').hidden = false;
    }

    #reset() {
        this.#isBusy = false;
        this.querySelector('input[name=answer]').value = '';
    }
}

customElements.define('ob-passkey', Passkey);
