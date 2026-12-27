// The form for turning an extension on. Keeps the buttons marked data-needs-consent off until the box marked data-consent
// is ticked; that box is also required, so without this script the browser still asks, and the server refuses anyway.
// With all administrations chosen, the list of administrations is off, because its ticks do not count. Only this script
// turns it off, so without it the list stays usable and the hint says the ticks do not count.
class Activation extends HTMLElement {
    #listeners;

    connectedCallback() {
        this.#listeners = new AbortController();
        this.addEventListener('change', () => this.#update(), { signal: this.#listeners.signal });
        this.#update();
    }

    disconnectedCallback() {
        this.#listeners.abort();
    }

    #update() {
        const box = this.querySelector('[data-consent]');
        const chosen = this.querySelector('[data-chosen]');

        this.querySelectorAll('[data-needs-consent]').forEach((button) => {
            button.disabled = !box?.checked;
        });

        if (chosen) chosen.disabled = !!this.querySelector('input[name="for"][value="all"]:checked');
    }
}

customElements.define('ob-activation', Activation);
