import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';

function QrCopy({code, label}) {
    const [status, setStatus] = useState('');
    const timeout = useRef(null);
    useEffect(() => () => clearTimeout(timeout.current), []);
    async function copy() {
        clearTimeout(timeout.current);
        try {
            await navigator.clipboard.writeText(code.textContent.trim());
            setStatus('Αντιγράφηκε.');
        } catch {
            // The QR value stays visible and selectable even without clipboard access.
            setStatus('Δεν έγινε αντιγραφή. Επίλεξε το κείμενο και αντέγραψέ το.');
        }
        timeout.current = setTimeout(() => setStatus(''), 6500);
    }

    return <div className="iai-review-copy-actions">
        <button type="button" className="iai-work-secondary" aria-label={label} onClick={copy}>Αντιγραφή QR</button>
        <span role="status">{status}</span>
    </div>;
}

for (const [index, node] of [...document.querySelectorAll('[data-iai-review-copy]')].entries()) {
    const code = node.closest('.iai-review-qr')?.querySelector('[data-iai-review-code]');
    if (code) {
        createRoot(node).render(<QrCopy code={code} label={'Αντιγραφή QR ' + (index + 1)} />);
    }
}
