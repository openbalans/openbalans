// How htmx works under our script policy: ADR-0005.
import './htmx-ignore-config.js';
import htmx from 'htmx.org';
import 'htmx.org/dist/ext/hx-csp.js';

// An injected name hides a property: that of a field one of its form, that of a form one of the document.
// The prototype is out of its reach.
const call = (method, element, ...values) => Element.prototype[method].call(element, ...values);
const query = (selector) => [...Document.prototype.querySelectorAll.call(document, selector)];
const parentOf = (element) => Reflect.get(Node.prototype, 'parentElement', element);

// Scripts with different nonces mean that at least one was injected, so then nothing is trusted.
const nonces = new Set(query('script[nonce]').map((script) => script.nonce));
const pageNonce = nonces.size === 1 ? [...nonces][0] : null;
const csrfToken = () => query('meta[name=csrf-token]')[0]?.content;
const isTrusted = (element) => !!pageNonce && !!element && call('getAttribute', element, 'hx-nonce') === pageNonce;

// hx-csp only looks at elements that send a request, but those also read :inherited attributes from their ancestors.
function strip(elements) {
    for (const element of elements) {
        const names = call('getAttributeNames', element).filter((name) => /^(data-)?hx-/.test(name));

        if (names.length === 0 || isTrusted(element)) continue;

        names.forEach((name) => call('removeAttribute', element, name));
        console.error(`Removed htmx attributes without a valid nonce from ${element.localName}#${call('getAttribute', element, 'id')}`);
    }
}

function* ancestors(element) {
    while ((element = parentOf(element))) yield element;
}

const refuseCode = function () {
    throw new Error('Code in htmx attributes is not allowed (SEC-6)');
};

const registered = htmx.registerExtension('openbalans', {
    init: (api) => api.initSecurity(null, refuseCode, refuseCode),

    htmx_before_process: (root) => strip([root, ...call('querySelectorAll', root, '*'), ...ancestors(root)]),

    // hx-csp has already replaced the nonce of the response by that of the page.
    htmx_before_swap: (element, { ctx, tasks }) => {
        // Only a validation answer may replace what the user typed. htmx:response:error still fires.
        if (ctx.response?.status >= 400 && ctx.response.status !== 422) return false;

        const allowed = tasks.filter(({ type, fragment }) => type === 'main' || (type === 'oob' && isTrusted(fragment.firstElementChild)));

        tasks.filter((task) => !allowed.includes(task)).forEach(({ type }) => console.error(`Dropped an untrusted ${type} swap`));
        tasks.splice(0, Infinity, ...allowed);
        tasks.forEach(({ fragment }) => strip(fragment.querySelectorAll('*')));
    },

    htmx_config_request: (element, { ctx: { request } }) => {
        const isWrite = !['GET', 'HEAD'].includes(request.method);
        const isOwn = new URL(request.action, location.href).origin === location.origin;

        if (isWrite && isOwn) {
            request.headers['X-CSRF-TOKEN'] = csrfToken();
        }
    },
});

const posts = ({ target: form, submitter }) => {
    const method = (submitter && call('getAttribute', submitter, 'formmethod')) ?? call('getAttribute', form, 'method');

    return method?.toLowerCase() === 'post';
};

// An extra next to the token below: stops an injected form or button before it sends what the user typed.
window.addEventListener('submit', (event) => {
    const { target: form, submitter } = event;
    const redirects = submitter && call('getAttribute', submitter, 'formaction') !== null;

    if (!posts(event) || (isTrusted(form) && (!redirects || isTrusted(submitter)))) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    console.error('Blocked a form without a valid nonce');
}, true);

// Forms carry no token in their HTML, because an injected form around ours would take it over. After htmx, which
// cancels the event and sends the token as a header.
window.addEventListener('submit', (event) => {
    if (event.defaultPrevented || !posts(event) || !isTrusted(event.target)) return;

    EventTarget.prototype.addEventListener.call(event.target, 'formdata', ({ formData }) => formData.set('_token', csrfToken()), { once: true });
});

// A configured allow-list means that an injected configuration got through, and hx-csp may be missing.
if (!pageNonce || registered === false || htmx.config.extensions) {
    htmx.process = () => {};
    console.error('htmx is off: its protection did not start');
}
