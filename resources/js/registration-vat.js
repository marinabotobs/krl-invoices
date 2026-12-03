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
        inactive: ['Το ΑΦΜ εμφανίζεται ανενεργό στην ΑΑΔΕ. Έλεγξέ το πριν συνεχίσεις.', 'AADE lists the VAT number as inactive. Check it before continuing.'],
        missing: ['Δεν βρέθηκαν στοιχεία. Συμπλήρωσέ τα χειροκίνητα.', 'No details found. You can enter them manually.'],
        unavailable: ['Η αναζήτηση δεν είναι διαθέσιμη. Μπορείς να συνεχίσεις χειροκίνητα.', 'Lookup is unavailable. You can continue manually.'],
    };
    const show = key => { status.textContent = copy[key][english ? 1 : 0]; };
    const company = document.getElementById('company_name');
    const address = document.getElementById('company_address');
    const clean = value => value.replace(/[\s.\-]+/g, '').replace(/^(?:EL|GR|ΕΛ)(?=\d)/iu, '');
    const valid = value => /^\d{9}$/.test(value) && value !== '000000000'
        && [...value.slice(0, 8)].reduce((acc, digit, i) => acc + Number(digit) * 2 ** (8 - i), 0) % 11 % 10 === Number(value[8]);
    let autofilled = null, timer, active, lastCompleted = null;

    async function lookup({manual = false} = {}) {
        const requested = clean(field.value);
        if (!valid(requested)) {
            if (manual) show('invalid');
            return;
        }
        if (!manual && lastCompleted === requested) return;
        if (active?.vat === requested) return;
        active?.controller.abort();
        const controller = new AbortController();
        const attempt = { vat: requested, controller };
        active = attempt;
        const beforeCompany = company.value, beforeAddress = address.value;
        action.disabled = true;
        show('busy');
        try {
            const response = await fetch(root.dataset.lookupUrl, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Content-Type':'application/json','Accept':'application/json',
                    'X-CSRF-TOKEN':root.closest('form').querySelector('[name=_token]').value},
                body: JSON.stringify({vat_number:requested}),
            });
            const result = await response.json();
            if (active !== attempt || clean(field.value) !== requested) return;
            if (response.ok && result.status === 'found') {
                autofilled = {vat: requested};
                if (typeof result.name === 'string' && result.name && company.value === beforeCompany) {
                    company.value = result.name;
                    autofilled.name = result.name;
                }
                if (typeof result.address === 'string' && result.address && address.value === beforeAddress) {
                    address.value = result.address;
                    autofilled.address = result.address;
                }
                lastCompleted = requested;
                show('found');
            } else {
                if (['not_found','inactive'].includes(result.status)) lastCompleted = requested;
                show(result.status === 'invalid' ? 'invalid' : result.status === 'inactive' ? 'inactive' : result.status === 'not_found' ? 'missing' : 'unavailable');
            }
        } catch {
            if (!controller.signal.aborted && active === attempt && clean(field.value) === requested) show('unavailable');
        } finally {
            if (active === attempt) {
                active = null;
                action.disabled = false;
            }
        }
    }

    field.addEventListener('input', () => {
        const vat = clean(field.value);
        clearTimeout(timer);
        if (active && active.vat !== vat) {
            active.controller.abort();
            active = null;
            action.disabled = false;
        }
        if (autofilled && autofilled.vat !== vat) {
            if (autofilled.name === company.value) company.value = '';
            if (autofilled.address === address.value) address.value = '';
            autofilled = null;
            lastCompleted = null;
        }
        if (active?.vat !== vat) status.textContent = '';
        if (valid(vat)) timer = setTimeout(() => lookup(), 500);
    });
    action.addEventListener('click', () => {
        clearTimeout(timer);
        lookup({manual:true});
    });
}
