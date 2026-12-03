import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Building2, ChevronLeft, ChevronRight, FileText, Plus, Search, Upload, X } from 'lucide-react';
import '../../../public/css/invoiceai-accounting.css';

const number = new Intl.NumberFormat('el-GR');
const plural = (n, one, many) => n === 1 ? one : many;
const initials = name => {
    const words = name.replace(/^demo\s*·\s*/i, '').split(/[\s\p{P}]+/u).filter(Boolean);
    return words.slice(0, 2).map(word => Array.from(word)[0]).join('').toLocaleUpperCase('el');
};

function AccountingOffice({ data }) {
    const [opening, setOpening] = useState(Boolean(data.errors.name || data.errors.vat));
    const [search, setSearch] = useState(data.query);
    const input = useRef(null), add = useRef(null);
    function close() { setOpening(false); add.current?.focus(); }
    useEffect(() => { if (opening) input.current?.focus(); }, [opening]);

    const canCreate = data.canAdd && !data.clientLimitReached;
    return <div className="iai-office">
        <header className="iai-office-head">
            <div>
                <p className="iai-office-context"><Building2 size={15} aria-hidden="true"/>{data.name}</p>
                <h1>Πελάτες γραφείου</h1>
                <p className="iai-office-lede">Διάλεξε πελάτη για να ανεβάσεις ή να δεις τα παραστατικά του.</p>
            </div>
            <div className="iai-office-head-tools">
                <a className="iai-work-secondary" href={data.documents}><FileText size={16} aria-hidden="true"/>Όλα τα παραστατικά</a>
                {canCreate && <button ref={add} type="button" className="iai-work-primary" aria-expanded={opening} aria-controls="office-new-client" onClick={() => opening ? close() : setOpening(true)}><Plus size={18} aria-hidden="true"/>Νέος πελάτης</button>}
            </div>
        </header>
        {(data.clientLimit !== null || data.invoiceLimit !== null || data.unlimitedPreviewUploads) &&
            <section className="iai-work-panel" aria-label="Όρια γραφείου">
                {data.manualInvoiceContract && <strong>Ειδική συμφωνία γραφείου</strong>}
                {data.clientLimit !== null && <p>Πελάτες γραφείου: {number.format(data.total)} / {number.format(data.clientLimit)}.
                    {data.clientSlotsRemaining > 0 ? ' Απομένουν '+number.format(data.clientSlotsRemaining)+'.' : ' Συμπληρώθηκε το όριο πελατών.'}</p>}
                {data.unlimitedPreviewUploads
                    ? <p>Δοκιμαστικές μεταφορτώσεις χωρίς όριο.</p>
                    : data.invoiceLimit !== null && <p>Παραστατικά μήνα: {number.format(data.invoiceUsed ?? 0)} / {number.format(data.invoiceLimit)}.</p>}
            </section>}
        {canCreate && <section id="office-new-client" hidden={!opening} className="iai-office-add" aria-labelledby="office-new-title">
            <div><h2 id="office-new-title">Νέος πελάτης</h2><p>Τα παραστατικά του θα οργανώνονται σε δική του λίστα.</p></div>
            <form action={data.create} method="post">
                <input type="hidden" name="_token" value={data.token}/>
                <div>
                    <label htmlFor="office-client-name">Επωνυμία</label>
                    <input id="office-client-name" ref={input} name="name" defaultValue={data.old.name} maxLength={180} required aria-invalid={Boolean(data.errors.name)} aria-describedby={data.errors.name ? 'office-name-error' : undefined}/>
                    {data.errors.name && <p className="iai-office-field-error" id="office-name-error" role="alert">{data.errors.name}</p>}
                </div>
                <div>
                    <label htmlFor="office-client-vat">ΑΦΜ <small>(προαιρετικό)</small></label>
                    <input id="office-client-vat" name="vat_number" defaultValue={data.old.vat} inputMode="numeric" pattern="[0-9]{9}" maxLength={9} aria-invalid={Boolean(data.errors.vat)} aria-describedby={data.errors.vat ? 'office-vat-error' : undefined}/>
                    {data.errors.vat && <p className="iai-office-field-error" id="office-vat-error" role="alert">{data.errors.vat}</p>}
                </div>
                <div className="iai-office-form-tools"><button type="submit" className="iai-work-primary">Προσθήκη πελάτη</button><button type="button" className="iai-work-secondary" onClick={close}>Ακύρωση</button></div>
            </form>
        </section>}
        <section className="iai-office-panel" aria-labelledby="office-list">
            <div className="iai-office-toolbar">
                <div className="iai-office-list-title"><h2 id="office-list">Πελατολόγιο</h2><span>{number.format(data.query ? data.matched : data.total)} {plural(data.query ? data.matched : data.total, 'πελάτης', 'πελάτες')}</span></div>
                <form className="iai-office-search" role="search" method="get" action={data.index}>
                    <label><Search size={16} aria-hidden="true"/><input type="search" aria-label="Αναζήτηση πελάτη" name="q" value={search} onChange={event => setSearch(event.target.value)} maxLength={100} placeholder="Επωνυμία ή ΑΦΜ"/></label>
                    <button type="submit" className="iai-work-secondary">Αναζήτηση</button>
                    {data.query && <a className="iai-office-clear" href={data.index} aria-label="Καθαρισμός αναζήτησης"><X size={17} aria-hidden="true"/></a>}
                </form>
            </div>
            {data.rows.length > 0 ? <table className="iai-office-table" role="table">
                <thead role="rowgroup"><tr role="row"><th scope="col">Πελάτης</th><th scope="col">ΑΦΜ</th><th scope="col">Παραστατικά</th><th scope="col">Ενέργειες</th></tr></thead>
                <tbody role="rowgroup">{data.rows.map(row => <tr role="row" key={row.id}>
                    <th scope="row"><a className="iai-office-client" href={row.documents}><span aria-hidden="true">{initials(row.name) || '•'}</span><strong>{row.name}</strong></a></th>
                    <td role="cell"><span className="iai-office-mobile">ΑΦΜ</span><span className="iai-office-number">{row.vat || '—'}</span></td>
                    <td role="cell"><span className="iai-office-mobile">Παραστατικά</span><a className="iai-office-documents" href={row.documents} aria-label={'Παραστατικά: ' + row.name}><FileText size={15} aria-hidden="true"/>{number.format(row.count)}</a></td>
                    <td role="cell"><div className="iai-office-client-actions"><a className="iai-work-secondary iai-office-upload" href={row.upload} aria-label={'Ανέβασμα για ' + row.name}><Upload size={15} aria-hidden="true"/>Ανέβασμα</a>{row.pdfBatch&&<a className="iai-work-secondary" aria-label={'Μαζικό PDF για ' + row.name} href={row.pdfBatch}>Μαζικό PDF</a>}{row.mydata&&<a className="iai-work-secondary" aria-label={'myDATA Sandbox για ' + row.name} href={row.mydata}>myDATA</a>}</div></td>
                </tr>)}</tbody>
            </table> : <div className="iai-office-empty">
                <Building2 size={25} aria-hidden="true"/>
                <strong>{data.query ? 'Δεν βρέθηκε πελάτης' : 'Δεν έχεις προσθέσει πελάτες ακόμη'}</strong>
                <p>{data.query ? 'Δοκίμασε άλλη επωνυμία ή ΑΦΜ.' : 'Πρόσθεσε τον πρώτο για να ξεκινήσεις την ανάλυση των παραστατικών του.'}</p>
            </div>}
            {data.lastPage > 1 && <nav className="iai-office-pages" aria-label="Σελίδες πελατολογίου">
                {data.previous ? <a href={data.previous} rel="prev"><ChevronLeft size={17}/>Προηγούμενη</a> : <span/>}
                <span>Σελίδα {data.page} από {data.lastPage}</span>
                {data.next ? <a href={data.next} rel="next">Επόμενη<ChevronRight size={17}/></a> : <span/>}
            </nav>}
        </section>
    </div>;
}

export function mountAccountingOffice() {
    for (const node of document.querySelectorAll('[data-invoiceai-office]')) {
        const data = JSON.parse(node.querySelector('script[type="application/json"]').textContent);
        createRoot(node).render(<AccountingOffice data={data}/>);
    }
}
