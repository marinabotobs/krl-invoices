const root = document.querySelector('[data-registration-vat][data-lookup-url]');
if (root) {
    const field = root.querySelector('#vat_number');
    const action = root.querySelector('[data-vat-action]');
    const status = root.querySelector('[data-vat-status]');
    const english = document.documentElement.lang === 'en';
    const copy = {
        busy: ['Αναζήτηση στοιχείων…', 'Looking up business details…'],
        found: ['Τα στοιχεία συμπληρώθηκαν. Έλεγξέ τα πριν συνεχίσεις.', 'Details filled in. Review them before continuing.'],
        invalid: ['Το ΑΦΜ δεν είναι έγκυρο. Έλεγξε τα 9 ψηφία.', 'The Greek VAT number is invalid. Check the nine digits.'],
        missing: ['Δεν βρέθηκαν στοιχεία. Συμπλήρωσέ τα χειροκίνητα.', 'No details found. You can enter them manually.'],
        unavailable: ['Η αναζήτηση δεν είναι διαθέσιμη. Μπορείς να συνεχίσεις χειροκίνητα.', 'Lookup is unavailable. You can continue manually.'],
    };
    const show = key => { status.textContent = copy[key][english ? 1 : 0]; };
    const company = document.getElementById('company_name');
    const address = document.getElementById('company_address');
    let autofilled = null;
    field.addEventListener('input', () => {
        if (autofilled) {
            if (company.value === autofilled.name) company.value = '';
            if (address.value === autofilled.address) address.value = '';
            autofilled = null;
        }
        status.textContent = '';
    });
    action.addEventListener('click', async () => {
        const requested = field.value;
        const beforeCompany = company.value, beforeAddress = address.value;
        action.disabled = true;
        show('busy');
        try {
            const response = await fetch(root.dataset.lookupUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type':'application/json','Accept':'application/json',
                    'X-CSRF-TOKEN':root.closest('form').querySelector('[name=_token]').value},
                body: JSON.stringify({vat_number:requested}),
            });
            const result = await response.json();
            if (field.value !== requested) return;
            if (response.ok && result.status === 'found') {
                if (company.value === beforeCompany) company.value = result.name;
                if (address.value === beforeAddress) address.value = result.address;
                autofilled = result;
                show('found');
            } else {
                show(result.status === 'invalid' ? 'invalid' : result.status === 'not_found' ? 'missing' : 'unavailable');
            }
        } catch {
            if (field.value === requested) show('unavailable');
        } finally {
            action.disabled = false;
        }
    });
}
