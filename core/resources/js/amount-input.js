import { toDecimal, toDutch } from './amount.js';

// Wraps a normal text field. If this script fails, that field still works: the server reads Dutch notation too.
// Listens on itself and the document, never on the field, because a swap may replace the field.
class AmountInput extends HTMLElement {
    #listeners;

    connectedCallback() {
        this.#listeners = new AbortController();
        const { signal } = this.#listeners;

        this.addEventListener('change', ({ target }) => this.#format(target), { signal });
        document.addEventListener('formdata', (event) => this.#submit(event), { signal });
    }

    disconnectedCallback() {
        this.#listeners.abort();
    }

    #format(input) {
        const decimal = toDecimal(input.value);

        if (decimal !== null) input.value = toDutch(decimal);
    }

    // Text that is not an amount goes out unchanged, so the server can reject it.
    #submit({ target: form, formData }) {
        const input = this.querySelector('input');

        if (!input?.name || input.form !== form) return;

        // Covers all fields with this name at once; doing so again for the next field changes nothing.
        const values = formData.getAll(input.name);
        formData.delete(input.name);
        values.forEach((value) => formData.append(input.name, typeof value === 'string' ? (toDecimal(value) ?? value) : value));
    }
}

customElements.define('ob-amount-input', AmountInput);
