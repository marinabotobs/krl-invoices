(() => {
    const root = document.querySelector('[data-pdf-review]');
    if (!root) return;
    const q = (selector) => root.querySelector(selector);
    const total = Number(root.dataset.pages);
    const uncertain = new Set(JSON.parse(root.dataset.review));
    const ranges = q('#pdf-review-ranges');
    const pageInput = q('#pdf-review-page');
    const image = q('[data-pdf-image]');
    const scroll = q('[data-pdf-scroll]');
    const hint = q('[data-pdf-scroll-hint]');
    const manual = q('[data-pdf-manual]');
    const reset = q('[data-pdf-reset]');
    const strip = q('[data-pdf-strip]');
    const submitButtons = root.querySelectorAll('button[type="submit"]');
    const status = q('#pdf-review-status');
    const groups = q('[data-pdf-groups]');
    const toggle = q('[data-pdf-toggle]');
    const viewer = q('#pdf-review-viewer');
    const caption = q('[data-pdf-preview-label]');
    let page = 1;
    let groupKey = null;
    let revealViewer = false;
    let stackKey = null;
    let stack = [];
    let scrollFrame = 0;
    const source = image?.dataset.base;

    function bounds(plan = parse()) {
        return plan?.find(([first, last]) => first <= page && page <= last) || [page, page];
    }

    function jumpInsideStack() {
        const card = stack.find(item => Number(item.dataset.page) === page);
        if (card) {
            scroll.scrollTop += card.getBoundingClientRect().top - scroll.getBoundingClientRect().top - scroll.clientTop;
        }
    }

    function syncStack(plan) {
        if (!scroll) return;
        const [first, last] = bounds(plan);
        const key = first + ':' + last;
        if (key === stackKey) return;
        stackKey = key;
        hint.hidden = false;
        hint.textContent = first === last ? 'Αυτό το έγγραφο έχει μία σελίδα.'
            : 'Κύλιση μόνο για τις σελίδες ' + first + '–' + last + ' του επιλεγμένου εγγράφου.';
        const fragment = document.createDocumentFragment();
        stack = [];
        for (let n = first; n <= last; n++) {
            const figure = document.createElement('figure');
            figure.className = 'iai-pdf-sheet';
            figure.dataset.page = n;
            const label = document.createElement('figcaption');
            label.textContent = 'Σελίδα ' + n + ' του αρχικού PDF';
            const paper = document.createElement('div');
            paper.className = 'iai-pdf-sheet-paper';
            const preview = document.createElement('img');
            preview.alt = 'Προεπισκόπηση σελίδας ' + n;
            preview.loading = n === page ? 'eager' : 'lazy';
            preview.decoding = 'async';
            const failure = document.createElement('p');
            failure.hidden = true;
            failure.textContent = 'Η σελίδα δεν φορτώθηκε. Μπορείς να κατεβάσεις το πρωτότυπο.';
            preview.addEventListener('error', () => { preview.hidden = true; failure.hidden = false; });
            preview.src = source.replace(/\/0$/, '/' + n);
            paper.append(preview, failure);
            figure.append(label, paper);
            fragment.append(figure);
            stack.push(figure);
        }
        scroll.replaceChildren(fragment);
        jumpInsideStack();
    }

    function revealOnPhone() {
        if (!revealViewer) return;
        revealViewer = false;
        requestAnimationFrame(() => viewer.scrollIntoView({block: 'start', behavior: 'instant'}));
    }

    function parse() {
        let next = 1;
        const out = [];
        for (const token of ranges.value.replace(/[–—]/g, '-').split(',')) {
            const match = token.match(/^\s*([1-9][0-9]{0,2})(?:\s*-\s*([1-9][0-9]{0,2}))?\s*$/);
            if (!match) return null;
            const first = Number(match[1]);
            const last = Number(match[2] || match[1]);
            if (first !== next || last < first || last > total) return null;
            out.push([first, last]);
            next = last + 1;
        }
        return next === total + 1 ? out : null;
    }

    function update() {
        const plan = parse();
        status.textContent = plan ? 'Καλύπτονται και οι ' + total + ' σελίδες, χωρίς κενά ή διπλοεγγραφές.'
            : 'Τα όρια πρέπει να καλύπτουν όλες τις σελίδες μία φορά, με τη σειρά.';
        q('[data-pdf-count]').textContent = plan ? plan.length + (plan.length === 1 ? ' προτεινόμενο έγγραφο' : ' προτεινόμενα έγγραφα') : 'Έλεγξε τα όρια';
        submitButtons.forEach(button => { button.disabled = !plan; });
        reset.hidden = ranges.value === ranges.dataset.original;
        const starts = new Set((plan || []).map(([first]) => first));
        strip.querySelectorAll('button').forEach(button => {
            const n = Number(button.dataset.pdfJump);
            button.classList.toggle('is-start', starts.has(n));
            button.classList.toggle('needs-review', uncertain.has(n));
            button.setAttribute('aria-current', n === page ? 'page' : 'false');
            button.setAttribute('aria-label', 'Σελίδα ' + n + (starts.has(n) ? ', αρχή εγγράφου' : '')
                + (uncertain.has(n) ? ', θέλει έλεγχο' : ''));
        });
        const nextGroupKey = JSON.stringify(plan);
        if (groupKey !== nextGroupKey) {
            groupKey = nextGroupKey;
            groups.replaceChildren();
            (plan || []).forEach(([first, last], index) => {
                const button = document.createElement('button');
                button.className = 'iai-work-secondary';
                button.type = 'button';
                button.dataset.pdfJump = first;
                button.setAttribute('aria-controls', 'pdf-review-image');
                const left = document.createElement('span');
                left.textContent = 'Έγγραφο ' + (index + 1);
                const right = document.createElement('span');
                right.textContent = first === last ? 'Σελίδα ' + first : 'Σελίδες ' + first + '–' + last;
                if ([...uncertain].some(number => number >= first && number <= last)) right.textContent += ' · Έλεγχος';
                button.append(left, right);
                groups.append(button);
            });
        }
        syncStack(plan);
        const activeGroup = plan?.findIndex(([first, last]) => first <= page && page <= last) ?? -1;
        Array.from(groups.children).forEach((button, index) => {
            if (index === activeGroup) button.setAttribute('aria-current', 'true');
            else button.removeAttribute('aria-current');
        });
        if (caption) {
            const nextCaption = (activeGroup >= 0 ? 'Έγγραφο ' + (activeGroup + 1) + ' · ' : '') + 'Σελίδα ' + page + ' από ' + total;
            if (caption.textContent !== nextCaption) caption.textContent = nextCaption;
        }
        const start = plan?.some(([first]) => first === page);
        if (toggle) toggle.textContent = page === 1 ? 'Εδώ ξεκινά το πρώτο έγγραφο'
            : start ? 'Ένωση με το προηγούμενο' : 'Νέο έγγραφο εδώ · σελίδα ' + page;
        if (toggle) toggle.disabled = !plan || page === 1;
        const [first, last] = bounds(plan);
        if (pageInput) { pageInput.min = first; pageInput.max = last; pageInput.value = page; }
        root.querySelectorAll('[data-pdf-step]').forEach(button => {
            const target = page + Number(button.dataset.pdfStep);
            button.disabled = target < first || target > last;
        });
    }

    function navigate(value) {
        const next = Math.max(1, Math.min(total, Number(value) || 1));
        page = next;
        update();
        jumpInsideStack();
        const activePage = strip.querySelector('[aria-current="page"]');
        if (activePage) {
            const tab = activePage.getBoundingClientRect();
            const bar = strip.getBoundingClientRect();
            if (tab.left < bar.left) strip.scrollLeft -= bar.left - tab.left + 4;
            if (tab.right > bar.right) strip.scrollLeft += tab.right - bar.right + 4;
        }
    }

    function setRanges(value) {
        ranges.value = value;
        update();
        jumpInsideStack();
    }

    if (image) {
        q('[data-pdf-navigation]').hidden = false;
        q('[data-pdf-actions]').hidden = false;
        q('[data-pdf-page-picker]').hidden = false;
        const pageButtons = document.createDocumentFragment();
        for (let n = 1; n <= total; n++) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = n;
            button.dataset.pdfJump = n;
            pageButtons.append(button);
        }
        strip.append(pageButtons);
        scroll.addEventListener('scroll', () => {
            if (scrollFrame) return;
            scrollFrame = requestAnimationFrame(() => {
                scrollFrame = 0;
                const line = scroll.getBoundingClientRect().top + Math.min(scroll.clientHeight / 4, 110);
                const current = stack.find(card => card.getBoundingClientRect().bottom > line) || stack.at(-1);
                const visiblePage = Number(current?.dataset.page);
                if (visiblePage && visiblePage !== page) { page = visiblePage; update(); }
            });
        }, {passive: true});
        const navigateWithin = () => {
            const [first, last] = bounds();
            navigate(Math.max(first, Math.min(last, Number(pageInput.value) || first)));
        };
        pageInput.addEventListener('change', navigateWithin);
        pageInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') { event.preventDefault(); navigateWithin(); }
        });
    }
    groups.hidden = !image;
    root.addEventListener('click', (event) => {
        const jump = event.target.closest('[data-pdf-jump]');
        if (jump && image) {
            const wasGroup = groups.contains(jump);
            revealViewer = wasGroup && window.matchMedia('(max-width: 760px)').matches;
            navigate(jump.dataset.pdfJump);
            revealOnPhone();
        }
        const step = event.target.closest('[data-pdf-step]');
        if (step) navigate(page + Number(step.dataset.pdfStep));
    });
    toggle?.addEventListener('click', () => {
        const plan = parse();
        if (!plan || page <= 1) return;
        const starts = plan.map(([first]) => first);
        const index = starts.indexOf(page);
        if (index >= 0) starts.splice(index, 1);
        else starts.push(page);
        starts.sort((a, b) => a - b);
        setRanges(starts.map((first, i) => {
            const last = (starts[i + 1] || total + 1) - 1;
            return first === last ? first : first + '–' + last;
        }).join(', '));
    });
    q('[data-pdf-reset]').addEventListener('click', () => setRanges(ranges.dataset.original));
    ranges.addEventListener('input', update);
    if (!q('[data-pdf-input-error]')) manual.open = false;
    update();
})();
