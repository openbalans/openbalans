// One form in steps: each [data-step] is a fieldset, and only the first is shown at the start. Nothing is sent before the last
// step, so the server gets everything in one request.
class Steps extends HTMLElement {
    #listeners;

    connectedCallback() {
        this.#listeners = new AbortController();
        const { signal } = this.#listeners;

        // While capturing, so it comes before htmx. The browser has already checked the fields of this step.
        this.addEventListener('submit', (event) => {
            const next = this.#steps[this.#current + 1];
            if (!next) return;

            event.preventDefault();
            event.stopPropagation();
            this.#show(next);
        }, { signal, capture: true });

        this.addEventListener('click', ({ target }) => target.closest('[data-back]') && this.#show(this.#steps[this.#current - 1]), { signal });
        // Only the last step sends something. Somebody may have gone back while waiting, and would miss the answer.
        this.addEventListener('htmx:after:swap', () => this.#show(this.#steps.at(-1)), { signal });
        // The session of this page has ended, so every try would fail. A new page has a new token.
        this.addEventListener('htmx:response:error', ({ detail }) => detail.ctx.response.status === 419 && location.reload(), { signal });
    }

    disconnectedCallback() {
        this.#listeners.abort();
    }

    get #steps() {
        return [...this.querySelectorAll('[data-step]')];
    }

    get #current() {
        return this.#steps.findIndex((step) => !step.hidden);
    }

    // A later step is disabled while hidden, because the browser would check its empty fields.
    #show(shown) {
        const steps = this.#steps;

        steps.forEach((step, index) => {
            step.hidden = step !== shown;
            step.disabled = index > steps.indexOf(shown);
        });
        this.#focus(shown);
    }

    #focus(step) {
        step.querySelector('input')?.focus();
    }
}

customElements.define('ob-steps', Steps);
