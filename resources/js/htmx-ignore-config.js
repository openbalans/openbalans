// htmx reads its configuration once, while it loads, from the first <meta name="htmx-config"> anywhere in the page.
// We never use one, so each of them is injected. An import of its own, because only imports run before htmx.
// Through the prototype, because a form with that name hides document.querySelectorAll.
Document.prototype.querySelectorAll.call(document, 'meta[name="htmx-config"]').forEach((meta) => meta.remove());
