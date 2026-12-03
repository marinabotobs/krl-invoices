import React from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowDownToLine, ArrowLeft, ChevronLeft, ChevronRight, CircleCheck, CircleHelp, FileText, Search, ShoppingBag, Upload, X } from 'lucide-react';
import '../../../public/css/invoiceai-invoice-directory.css';

const number = new Intl.NumberFormat('el-GR');
const labels = {
    credit: ['Πιστωτικό myDATA', CircleHelp],
    cancelled: ['Ακυρώθηκε στο myDATA Sandbox', CircleHelp],
    order: ['Επιβεβαίωση παραγγελίας', ShoppingBag],
    review: ['Χρειάζεται έλεγχο', CircleHelp],
    uploaded: ['Ανέβηκε', Upload],
    analyzed: ['Αναλύθηκε', CircleCheck],
    simulation: ['Προσομοίωση SoftOne', FileText],
    sent: ['Καταχωρήθηκε στο SoftOne', CircleCheck],
    'erp-pending': ['Αποστολή χωρίς επιβεβαίωση', CircleHelp],
    'simulation-pending': ['Εκκρεμεί προσομοίωση', CircleHelp],
};

function Badge({name}) {
    const [label, Icon] = labels[name];
    return <span className={'iai-doc-status iai-doc-status--'+name}><Icon size={14} aria-hidden="true"/>{label}</span>;
}

function InvoiceDirectory({data}) {
    return <div className="iai-office iai-doc-directory">
        {data.clients && <a className="iai-doc-back" href={data.clients}><ArrowLeft size={17} aria-hidden="true"/>Πελάτες γραφείου</a>}
        <header className="iai-office-head">
            <div>
                <h1>Παραστατικά</h1>
                {data.clientName && <p className="iai-doc-client">Πελάτης: <strong>{data.clientName}</strong></p>}
                <p className="iai-office-lede">Δες τι ανέβηκε, τι αναλύθηκε και τι χρειάζεται έλεγχο.</p>
            </div>
            <div className="iai-office-head-tools">{data.export && <a className="iai-work-secondary" href={data.export}><ArrowDownToLine size={17} aria-hidden="true"/>Εξαγωγή CSV</a>}<a className="iai-work-primary" href={data.upload}><Upload size={17} aria-hidden="true"/>{data.office && !data.clientId ? 'Επιλογή πελάτη για ανέβασμα' : 'Νέα μεταφόρτωση'}</a></div>
        </header>
        <section className="iai-office-panel" aria-labelledby="office-doc-list">
            <div className="iai-office-toolbar">
                <div className="iai-office-list-title"><h2 id="office-doc-list">{data.query ? 'Αποτελέσματα' : 'Αρχείο παραστατικών'}</h2><span>{number.format(data.total)} {data.total === 1 ? 'παραστατικό' : 'παραστατικά'}</span></div>
                <form className="iai-office-search" role="search" method="get" action={data.index}>
                    {data.clientId && <input type="hidden" name="client" value={data.clientId}/>}
                    <label><Search size={16} aria-hidden="true"/><input type="search" name="q" aria-label="Αναζήτηση παραστατικών" placeholder="Εκδότης ή αριθμός" maxLength={100} defaultValue={data.query}/></label>
                    <button className="iai-work-secondary" type="submit">Αναζήτηση</button>
                    {data.query && <a className="iai-office-clear" href={data.clear} aria-label="Καθαρισμός αναζήτησης"><X size={17} aria-hidden="true"/></a>}
                </form>
            </div>
            {data.rows.length ? <table className="iai-office-table iai-doc-table" role="table">
                <thead role="rowgroup"><tr role="row"><th scope="col">Παραστατικό</th><th scope="col">Κατάσταση</th><th scope="col">Ανέβηκε</th><th scope="col">Ποσό</th><th scope="col">Έλεγχος</th></tr></thead>
                <tbody role="rowgroup">{data.rows.map(row => <tr role="row" key={row.id}>
                    <th scope="row"><a className="iai-doc-row-name" href={row.url}><FileText size={17} aria-hidden="true"/><span><strong>{row.issuer}</strong>{(row.number || row.date) && <small>{[row.number, row.date].filter(Boolean).join(' · ')}</small>}{row.state !== 'order' && row.issuerRegion && <small>{row.issuerRegion}</small>}</span></a></th>
                    <td role="cell"><span className="iai-office-mobile">Κατάσταση</span><div className="iai-doc-badges"><Badge name={row.state}/>{row.erp && <Badge name={row.erp}/>}</div></td>
                    <td role="cell"><span className="iai-office-mobile">Ανέβηκε</span><span className="iai-office-number">{row.uploaded || '—'}</span></td>
                    <td role="cell"><span className="iai-office-mobile">Ποσό</span><span className="iai-office-number">{row.amount || '—'}{row.amountLabel && <small className="iai-doc-amount-label">{row.amountLabel}</small>}</span></td>
                    <td role="cell"><a className="iai-work-secondary" href={row.url} aria-label={'Άνοιγμα: '+[row.issuer,row.number].filter(Boolean).join(' ')}>Άνοιγμα <ChevronRight size={15} aria-hidden="true"/></a></td>
                </tr>)}</tbody>
            </table> : <div className="iai-office-empty"><FileText size={25} aria-hidden="true"/>
                <strong>{data.query ? 'Δεν βρέθηκε αποτέλεσμα' : 'Δεν υπάρχουν ακόμη παραστατικά'}</strong>
                <p>{data.query ? 'Δοκίμασε άλλον εκδότη ή αριθμό.' : 'Οι μεταφορτώσεις θα εμφανιστούν εδώ μετά την επεξεργασία.'}</p>
            </div>}
            {data.lastPage>1 && <nav className="iai-office-pages" aria-label="Σελίδες παραστατικών">
                {data.previous ? <a href={data.previous} rel="prev"><ChevronLeft size={17} aria-hidden="true"/>Προηγούμενη</a> : <span/>}
                <span>Σελίδα {data.page} από {data.lastPage}</span>
                {data.next ? <a href={data.next} rel="next">Επόμενη<ChevronRight size={17} aria-hidden="true"/></a> : <span/>}
            </nav>}
        </section>
    </div>;
}

export function mountInvoiceDirectory() {
    for (const node of document.querySelectorAll('[data-invoiceai-invoice-directory]')) {
        const data = JSON.parse(node.querySelector('script[type="application/json"]').textContent);
        createRoot(node).render(<InvoiceDirectory data={data}/>);
    }
}
