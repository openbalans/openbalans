// The page where a person gives an agent access. The stylesheet hides proposing while no owned administration is
// checked; this script then chooses reading, so a hidden choice never stays chosen. Without it the server refuses
// proposing there anyway, and the page shows why (ADR-0021).
document.addEventListener('change', (event) => {
    const form = event.target.closest?.('.ob-consent-form');
    if (!form || form.querySelector('input[data-owned]:checked')) return;

    const read = form.querySelector('input[name="scope"][value="read"]');
    if (read) read.checked = true;
});
