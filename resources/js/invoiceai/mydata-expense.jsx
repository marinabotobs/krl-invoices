import React, { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Download, FileText } from 'lucide-react';
import '../../../public/css/invoiceai-mydata-expense.css';

// AADE myDATA v2.0.2 §8.10. These are choices, not recommendations or valid category/type combinations.
const categories = [
    ['category2_1', 'Αγορές εμπορευμάτων'],
    ['category2_2', 'Αγορές πρώτων / βοηθητικών υλών'],
    ['category2_3', 'Λήψη υπηρεσιών'],
    ['category2_4', 'Γενικά έξοδα με δικαίωμα έκπτωσης ΦΠΑ'],
    ['category2_5', 'Γενικά έξοδα χωρίς δικαίωμα έκπτωσης ΦΠΑ'],
    ['category2_6', 'Αμοιβές και παροχές προσωπικού'],
    ['category2_7', 'Αγορές παγίων'],
    ['category2_8', 'Αποσβέσεις παγίων'],
    ['category2_9', 'Έξοδα για λογαριασμό τρίτων'],
    ['category2_10', 'Έξοδα προηγούμενων χρήσεων'],
    ['category2_11', 'Έξοδα επόμενων χρήσεων'],
    ['category2_12', 'Λοιπές εγγραφές τακτοποίησης εξόδων'],
    ['category2_13', 'Αποθέματα έναρξης περιόδου'],
    ['category2_14', 'Αποθέματα λήξης περιόδου'],
    ['category2_95', 'Λοιπά πληροφοριακά στοιχεία εξόδων'],
];
const validCategory = value => categories.some(([code]) => code === value);
const empty = {category:'', type:'', notes:''};
const hints = {
    service: 'Πιθανή λήψη υπηρεσίας. Ο λογιστής επιβεβαιώνει την κατηγορία.',
    goods: 'Πιθανά αγαθά. Ο χαρακτηρισμός εξαρτάται από τη χρήση τους.',
    material: 'Πιθανό υλικό. Επιβεβαίωσε πώς χρησιμοποιείται.',
    possible_asset: 'Πιθανός εξοπλισμός. Ο λογιστής κρίνει αν είναι πάγιο.',
    review: 'Δεν προτάθηκε κατηγορία. Χρειάζεται έλεγχος.',
};
const textCell = value => {
    const raw = String(value ?? '');
    // Treat formula prefixes after Unicode controls/format/separators, and leading ASCII controls, as text.
    const safe = /^[\p{C}\p{Z}\s]*[=@+\-\uFF0B\uFF0D\uFF1D\uFF20]/u.test(raw) || /^[\x00-\x1f\x7f]/.test(raw)
        ? "'" + raw : raw;
    return '"' + safe.replace(/"/g, '""') + '"';
};
const moneyCell = value => {
    const raw = String(value ?? '');
    return /^-?\d+(?:\.\d{1,2})?$/.test(raw) ? raw.replace('.', ',') : '';
};

function ExpenseDraft({data}) {
    const [expanded, setExpanded] = useState(false);
    const [state, setState] = useState({});
    const [message, setMessage] = useState('');
    const [aiRunning, setAiRunning] = useState(false);
    const [aiMessage, setAiMessage] = useState('');
    const [suggestions, setSuggestions] = useState({});

    async function suggest() {
        if (!data.aiUrl || aiRunning) return;
        setAiRunning(true);
        setAiMessage('Το AI εξετάζει τις περιγραφές των γραμμών…');
        setSuggestions({});
        try {
            const response = await fetch(data.aiUrl, {
                method:'POST', credentials:'same-origin', cache:'no-store',
                headers:{'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
            });
            if (!response.ok) throw new Error('unavailable');
            const result = await response.json();
            if (result.status !== 'suggested' || !Array.isArray(result.lines)) throw new Error('unavailable');
            setSuggestions(Object.fromEntries(result.lines.map(row => [row.position, row])));
            setAiMessage('Οι ενδείξεις είναι έτοιμες. Καμία επιλογή δεν άλλαξε.');
        } catch {
            setAiMessage('Δεν ήταν διαθέσιμη η πρόταση AI. Μπορείς να συνεχίσεις χειροκίνητα.');
        } finally {
            setAiRunning(false);
        }
    }

    function update(line, key, value) {
        setMessage('');
        setState(previous => ({
            ...previous,
            [line]: {...(previous[line] ?? empty), [key]:value},
        }));
    }

    const marked = data.lines.filter(({position}) => validCategory(state[position]?.category)).length;
    const touched = Object.values(state).some(line =>
        validCategory(line.category) || line.type.trim() || line.notes.trim());

    function download() {
        if (!touched) return;
        const columns = ['Κατάσταση', 'Παραστατικό', 'Θέση στο InvoiceAI', 'Περιγραφή γραμμής',
            'Αξία γραμμής από την ανάγνωση', 'Νόμισμα', 'Κατηγορία προς έλεγχο', 'Κωδικός Ε3 προς έλεγχο', 'Σημειώσεις λογιστή'];
        const lines = data.lines.map(line => {
            const chosen = state[line.position] ?? empty;
            const cells = [
                textCell('ΠΡΟΣΧΕΔΙΟ — όχι για υποβολή'), textCell(data.number), textCell(line.position),
                textCell(line.description), moneyCell(line.amount), textCell(data.currency),
                textCell(validCategory(chosen.category) ? chosen.category : ''),
                textCell(chosen.type.trim().toUpperCase()), textCell(chosen.notes.trim()),
            ];
            return cells.join(';');
        });
        let blobUrl;
        try {
            blobUrl = URL.createObjectURL(new Blob(['\uFEFF' + [columns.map(textCell).join(';'), ...lines].join('\r\n') + '\r\n'],
                {type:'text/csv;charset=utf-8'}));
            const anchor = Object.assign(document.createElement('a'), {href:blobUrl, download:'invoiceai-mydata-expenses-draft.csv'});
            document.body.append(anchor);
            anchor.click();
            anchor.remove();
            setMessage('Η λήψη του προσχεδίου ξεκίνησε. Δεν στάλθηκαν δεδομένα.');
        } catch {
            setMessage('Δεν ήταν δυνατή η λήψη. Οι επιλογές παραμένουν στη σελίδα.');
        } finally {
            if (blobUrl) setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
        }
    }

    return <div className="iai-mydata-editor">
        <button type="button" className="iai-work-secondary" aria-expanded={expanded} aria-controls="mydata-expense-editor"
            onClick={() => setExpanded(!expanded)}><FileText size={17} aria-hidden="true"/>
            {expanded ? 'Απόκρυψη προσχεδίου' : 'Προετοιμασία ως έξοδο λήπτη'}</button>
        <div id="mydata-expense-editor" hidden={!expanded}>
            <p className="iai-mydata-advice">Συμπλήρωσε μόνο όσα γνωρίζεις. Οι επιλογές δεν ελέγχονται για συμβατότητα και δεν αποθηκεύονται όταν φύγεις από τη σελίδα. Ο λογιστής επιβεβαιώνει τους κωδικούς και τα ποσά.</p>
            {data.aiUrl && <div>
                <button type="button" className="iai-work-secondary" onClick={suggest} disabled={aiRunning}>
                    {aiRunning ? 'Γίνεται ανάλυση…' : 'Προτάσεις AI ανά γραμμή'}
                </button>
                <p className="iai-mydata-message" role="status">{aiMessage}</p>
            </div>}
            <ol className="iai-mydata-rows">
                {data.lines.map(line => {
                    const chosen = state[line.position] ?? empty;
                    const id = 'mydata-line-' + line.position;
                    const suggestion = suggestions[line.position];
                    return <li key={line.position}>
                        <fieldset className="iai-mydata-row" aria-labelledby={id}>
                            <div className="iai-mydata-row-head">
                                <div><h3 id={id}>Γραμμή {line.position}</h3><span>{line.description || 'Χωρίς περιγραφή'}</span></div>
                                <span className="iai-mydata-amount"><small>Αξία από την ανάγνωση</small>{line.displayAmount}</span>
                            </div>
                            {suggestion && Object.hasOwn(hints, suggestion.kind) && <div className="iai-mydata-advice">
                                <p><strong>Ένδειξη AI:</strong> {hints[suggestion.kind]}</p>
                                {suggestion.category === 'category2_3' && !chosen.category && <button type="button" className="iai-work-secondary"
                                    onClick={() => update(line.position, 'category', 'category2_3')}>Βάλε στο προσχέδιο: Λήψη υπηρεσιών</button>}
                            </div>}
                            <div className="iai-mydata-inputs">
                                <label>Κατηγορία εξόδου
                                    <select value={chosen.category} onChange={event => update(line.position, 'category', event.target.value)}>
                                        <option value="">Χωρίς επιλογή</option>
                                        {categories.map(([code, label]) => <option value={code} key={code}>{label} ({code})</option>)}
                                    </select>
                                </label>
                                <label>Κωδικός Ε3 <small>(αν είναι γνωστός)</small>
                                    <input type="text" maxLength={26} autoComplete="off" spellCheck={false} value={chosen.type}
                                        onChange={event => update(line.position, 'type', event.target.value)} />
                                </label>
                                <label className="iai-mydata-notes">Σημείωση για τον λογιστή
                                    <textarea rows={2} maxLength={400} value={chosen.notes}
                                        onChange={event => update(line.position, 'notes', event.target.value)} />
                                </label>
                            </div>
                        </fieldset>
                    </li>;
                })}
            </ol>
            <div className="iai-mydata-footer">
                <p>{marked} από {data.lines.length} {data.lines.length === 1 ? 'γραμμή' : 'γραμμές'} με επιλεγμένη κατηγορία.</p>
                <button className="iai-work-primary" type="button" onClick={download} disabled={!touched}>
                    <Download size={17} aria-hidden="true"/> Λήψη προσχεδίου CSV
                </button>
            </div>
            <span className="iai-mydata-message" role="status">{message}</span>
        </div>
    </div>;
}

for (const node of document.querySelectorAll('[data-invoiceai-mydata-expense]')) {
    const data = JSON.parse(node.querySelector('script[type="application/json"]').textContent);
    createRoot(node).render(<ExpenseDraft data={data}/>);
}
