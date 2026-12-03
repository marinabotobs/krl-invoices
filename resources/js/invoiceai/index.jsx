import { mountBilling, mountBillingDetails, mountWorkspaceNav } from './workspace-shell.jsx';
import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowDownToLine, ArrowRight, Braces, ChevronRight, Clipboard, FileText, LayoutGrid, List, Plus, QrCode, Search, Sparkles, Upload, X } from 'lucide-react';
import '../../../public/css/invoiceai-v2.css';

import jsQR from 'jsqr';
import QRCode from 'qrcode';

const demoQrValue = 'invoiceai:demo:DEMO-1042';
const sample = {
    invoice_number: 'DEMO-1042', invoice_date: '2026-12-01', currency: 'EUR',
    issuer: {name: 'Northstar Studio (demo)', vat_number: null},
    customer: {name: 'Atlas Retail (demo)', vat_number: null},
    line_items: [
        {description: 'Design services', quantity: 1, unit_price: 240, vat_rate: 24, line_total: 240},
        {description: 'Print setup', quantity: 2, unit_price: 30, vat_rate: 24, line_total: 60},
    ],
    totals: {subtotal: 300, vat_total: 72, grand_total: 372},
};
const json = JSON.stringify(sample, null, 2);
const tr = {
    el: { workspace:'Χώρος εργασίας', badge:'Συνθετικό δείγμα', source:'Πρωτότυπο', invoice:'Τιμολόγιο', demo:'ΔΕΙΓΜΑ', issuer:'Εκδότης', buyer:'Λήπτης', items:['Υπηρεσίες σχεδιασμού','Ρύθμιση εκτύπωσης'], total:'Σύνολο', fields:'Πεδία', extracted:'Δομημένα δεδομένα', pending:'Το αποτέλεσμα θα εμφανιστεί εδώ.', start:'Εξαγωγή δείγματος', running:'Εξαγωγή δείγματος…', done:'Το δείγμα είναι έτοιμο.', reset:'Ξανά', copy:'Αντιγραφή', copied:'Αντιγράφηκε', failed:'Η αντιγραφή δεν είναι διαθέσιμη. Μπορείς να κατεβάσεις το JSON.', download:'Λήψη JSON', local:'Προσομοίωση · Δεν αποστέλλεται αρχείο', net:'Καθαρή αξία', qrTitle:'Ανάγνωση QR', qrLoad:'Διάβασε το QR του δείγματος', qrFile:'Διάλεξε εικόνα QR (PNG ή JPG)', qrNote:'Ανάγνωση στη συσκευή. Δεν ανοίγουμε αυτόματα συνδέσμους και δεν στέλνουμε την εικόνα.', qrNone:'Δεν βρέθηκε αναγνώσιμο QR στην εικόνα.', qrBad:'Η εικόνα δεν μπόρεσε να διαβαστεί.', qrLarge:'Επίλεξε εικόνα έως 10 MB.', erpTitle:'Προεπισκόπηση SoftOne', erpNote:'Δοκιμή μόνο. Δεν γίνεται σύνδεση ή καταχώρηση στο SoftOne.', erpRequires:'Εκκρεμεί αντιστοίχιση: προμηθευτής, εταιρεία/υποκατάστημα, σειρά, είδη/υπηρεσίες και ΦΠΑ.' },
    en: { workspace:'Workspace', badge:'Synthetic sample', source:'Source document', invoice:'Invoice', demo:'SAMPLE', issuer:'Issuer', buyer:'Customer', items:['Design services','Print setup'], total:'Total', fields:'Fields', extracted:'Structured data', pending:'The result will appear here.', start:'Extract sample', running:'Extracting sample…', done:'Sample ready.', reset:'Reset', copy:'Copy', copied:'Copied', failed:'Clipboard unavailable. You can download the JSON instead.', download:'Download JSON', local:'Simulation · No document is sent', net:'Net amount', qrTitle:'Read a QR code', qrLoad:'Read the sample QR', qrFile:'Choose a QR image (PNG or JPG)', qrNote:'Decoding stays on this device. No links are opened automatically and no image is sent.', qrNone:'No readable QR code was found.', qrBad:'The image could not be read.', qrLarge:'Choose an image up to 10 MB.', erpTitle:'SoftOne preview', erpNote:'Dry run only. Does not connect to or create a SoftOne record.', erpRequires:'Mapping still required: supplier, company/branch, series, items/services and VAT.' },
};
const currency = (amount, locale, code='EUR') => new Intl.NumberFormat(locale, { style:'currency', currency:code }).format(amount);

function QrPreview({t}) {
    const [image, setImage] = useState('');
    const [result, setResult] = useState(null);
    const [message,setMessage] = useState('');
    const latest = useRef(0);
    useEffect(() => {
        let active = true;
        QRCode.toDataURL(demoQrValue, {margin:3,width:192}).then(url => {if (active) setImage(url);}).catch(() => {if (active) setMessage(t.qrBad);});
        return () => {active = false; latest.current++;};
    }, [t.qrBad]);

    async function read(src) {
        const job = ++latest.current;
        setMessage(''); setResult(null);
        const object = src instanceof File ? URL.createObjectURL(src) : null;
        try {
            const img = new Image();
            img.src = object || src;
            await img.decode();
            const scale = Math.min(1, 1800 / Math.max(img.naturalWidth, img.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
            const context = canvas.getContext('2d', {willReadFrequently:true});
            context.drawImage(img, 0, 0, canvas.width, canvas.height);
            const bytes = context.getImageData(0, 0, canvas.width, canvas.height);
            const found = jsQR(bytes.data, bytes.width, bytes.height);
            if (job === latest.current) {
                if (found) setResult(found.data);
                else setMessage(t.qrNone);
            }
        } catch { if (job === latest.current) setMessage(t.qrBad); }
        finally { if (object) URL.revokeObjectURL(object); }
    }

    return <section className="iai-extension">
        <h2><QrCode size={18}/>{t.qrTitle}</h2>
        <p>{t.qrNote}</p>
        <div className="iai-qr">
            {image && <img src={image} alt={t.badge} width={110} height={110}/>}
            <div>
                <button type="button" className="iai-sample-primary" onClick={()=>read(image)} disabled={!image}>{t.qrLoad}</button>
                <label>{t.qrFile}<input type="file" accept="image/png,image/jpeg" onChange={event=>{
                    const file=event.target.files?.[0];
                    event.target.value='';
                    if(!file) return;
                    if(file.size > 10 * 1024 * 1024){latest.current++;setResult(null);setMessage(t.qrLarge);return;}
                    read(file);
                }}/></label>
            </div>
        </div>
        <div aria-live="polite">{result!==null&&<code className="iai-qr-data">{result}</code>}{message&&<p>{message}</p>}</div>
    </section>;
}
const erpDraft = {
    mode:'preview_only',
    document_kind:'purchase_invoice',
    external_number:sample.invoice_number,
    document_date:sample.invoice_date,
    supplier_vat:sample.issuer.vat_number,
    currency:sample.currency,
    lines:sample.line_items.map(item=>({erp_item_id:null,...item})),
    totals:sample.totals,
    mapping_required:['company','branch','series','supplier','items','vat'],
};

function Sample({locale, expanded}) {
    const t = tr[locale] || tr.el;
    const [stage, setStage] = useState(expanded ? 'idle' : 'done');
    const [panel, setPanel] = useState('fields');
    const [notice, setNotice] = useState('');
    const timer = useRef(null);
    const status = useRef(null);
    useEffect(() => () => clearTimeout(timer.current), []);
    const money = n => currency(n, locale);
    function run() {
        setStage('running');
        setPanel('fields');
        setNotice('');
        status.current?.focus();
        timer.current = setTimeout(() => setStage('done'), 650);
    }
    function download() {
        const url = URL.createObjectURL(new Blob([json], {type:'application/json'}));
        const anchor = document.createElement('a');
        anchor.href = url; anchor.download = 'invoiceai-demo-1042.json';
        anchor.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    async function copy() {
        try { await navigator.clipboard.writeText(json); setNotice(t.copied); } catch { setNotice(t.failed); }
    }
    return <><div className={'iai-preview'+(expanded?' iai-preview--expanded':'')}>
        <div className="iai-windowbar"><span className="iai-dots" aria-hidden="true"><i/><i/><i/></span><strong>{t.workspace}</strong><span className="iai-chip"><span/>{t.badge}</span></div>
        <div className="iai-previewgrid">
            <section className="iai-source" aria-label={t.source}>
                <span className="iai-overline"><FileText size={13}/> {t.source}</span>
                <div className="iai-paper">
                    <div className="iai-paperhead"><span className="iai-docIcon"><FileText size={18}/></span><span className="iai-stamp">{t.demo}</span></div>
                    <strong>{t.invoice}</strong><small>DEMO-1042 · 01/12/2026</small>
                    <div className="iai-paperparty"><span>{t.issuer}</span><b>Northstar Studio</b></div>
                    <div className="iai-paperparty"><span>{t.buyer}</span><b>Atlas Retail</b></div>
                    <div className="iai-paperline"><span>{t.items[0]}</span><b>{money(240)}</b></div>
                    <div className="iai-paperline"><span>{t.items[1]}</span><b>{money(60)}</b></div>
                    <div className="iai-paperline iai-paperline--total"><span>{t.total}</span><b>{money(372)}</b></div>
                </div>
            </section>
            <section className="iai-result" aria-label={t.extracted} aria-busy={stage === 'running'}>
                <span className="iai-overline"><Sparkles size={13}/> {t.extracted}</span>
                {stage === 'done' ? <>
                    <div className="iai-tabs" role="group" aria-label={t.extracted}>
                        <button type="button" aria-pressed={panel==='fields'} onClick={() => {setPanel('fields');setNotice('');}}><List size={14}/>{t.fields}</button>
                        <button type="button" aria-pressed={panel==='json'} onClick={() => setPanel('json')}><Braces size={14}/>JSON</button>
                    </div>
                    {panel==='fields' ? <dl className="iai-field-list">
                        <div><dt>{t.issuer}</dt><dd>Northstar Studio</dd></div>
                        <div><dt>{t.buyer}</dt><dd>Atlas Retail</dd></div>
                        <div><dt>{t.net}</dt><dd>{money(300)}</dd></div>
                        <div><dt>{t.total}</dt><dd className="iai-amount">{money(372)}</dd></div>
                    </dl> : <div className="iai-json"><pre tabIndex={0}>{json}</pre><div><button type="button" onClick={copy}><Clipboard size={14}/>{t.copy}</button><button type="button" onClick={download}><ArrowDownToLine size={14}/>{t.download}</button></div><span className="iai-notice" aria-live="polite">{notice}</span></div>}
                </> : <div className={'iai-empty '+(stage==='running'?'is-running':'')}><Sparkles size={25}/><span>{stage==='running'?t.running:t.pending}</span></div>}
                <span ref={status} className="iai-sr" tabIndex={-1} role="status">{stage === 'done' ? t.done : stage==='running' ? t.running : ''}</span>
            </section>
        </div>
        <div className="iai-windowfoot"><span><span className="iai-mini-dot"/>{t.local}</span>
            {stage!=='running' && <button type="button" className={stage==='done'?'iai-rerun':'iai-sample-primary'} onClick={stage==='done'?()=>{setStage('idle');setNotice('');status.current?.focus();}:run}>{stage==='done'?t.reset:t.start}<ArrowRight size={15}/></button>}
        </div>
    </div>
    {expanded && <div className="iai-extensions">
        <QrPreview t={t}/>
        <section className="iai-extension">
            <h2><Braces size={18}/>{t.erpTitle}</h2>
            <p>{t.erpNote}</p><p>{t.erpRequires}</p>
            <div className="iai-json"><pre tabIndex={0}>{JSON.stringify(erpDraft,null,2)}</pre></div>
        </section>
    </div>}
    </>;
}

for (const node of document.querySelectorAll('[data-invoiceai-demo]')) {
    createRoot(node).render(<Sample locale={node.dataset.locale} expanded={node.dataset.expanded === 'true'}/>);
}

function Workspace({data}) {
    const [query, setQuery] = useState('');
    const normalize = s => String(s ?? '').toLocaleLowerCase('el').normalize('NFD').replace(/\p{M}/gu,'');
    const invoices = data.invoices.filter(i => normalize([i.issuer, i.number, i.date].join(' ')).includes(normalize(query.trim())));
    return <>
        <header className="iai-work-head"><div><span className="iai-eyecap">WORKSPACE / OVERVIEW</span><h1>Επισκόπηση</h1><p>{data.company || 'Ο χώρος εργασίας σου στο InvoiceAI'}</p></div><a className="iai-work-primary" href={data.urls.upload}><Plus size={19}/>Νέα μεταφόρτωση</a></header>
        <div className="iai-metrics">
            <article><span><FileText size={17}/> Όλα τα τιμολόγια</span><strong>{data.count}</strong></article>
            <article><span><LayoutGrid size={17}/> Αυτόν τον μήνα</span><strong>{data.month}</strong></article>
            <article><span><Sparkles size={17}/> {data.usage?.label ?? 'Χρήση'}</span><strong>{data.usage ? <>{data.usage.used}<small> / {data.usage.limit}</small></> : '—'}</strong>{data.usage && data.usage.limit > 0 && <progress aria-label={data.usage.label} max={data.usage.limit} value={data.usage.used}/>}</article>
        </div>
        <section className="iai-work-panel">
            <div className="iai-list-head"><div><h2>Πρόσφατα τιμολόγια</h2><p>Τα τελευταία αρχεία που επεξεργάστηκες.</p></div>{data.invoices.length>0&&<label className="iai-search"><Search size={16}/><input aria-label="Αναζήτηση στα πρόσφατα" value={query} onChange={e=>setQuery(e.target.value)} placeholder="Εκδότης ή αριθμός"/></label>}</div>
            {invoices.length ? <div className="iai-scroll"><table><thead><tr><th>Εκδότης</th><th>Παραστατικό</th><th>Ημερομηνία</th><th>Σύνολο</th></tr></thead><tbody>{invoices.map(i=><tr key={i.url}><th scope="row"><a href={i.url}><FileText size={16}/>{i.issuer || 'Χωρίς εκδότη'}</a></th><td>{i.number || '—'}</td><td>{i.date || '—'}</td><td>{i.total}</td></tr>)}</tbody></table></div> : <div className="iai-work-empty"><FileText size={28}/><strong>{query ? 'Δεν βρέθηκε αποτέλεσμα' : 'Δεν υπάρχουν ακόμη τιμολόγια'}</strong><p>{query ? 'Δοκίμασε άλλον εκδότη ή αριθμό.' : 'Ανέβασε το πρώτο σου αρχείο ή δες τη διαδικασία με ένα δείγμα.'}</p>{!query && <a className="iai-work-link" href={data.urls.demo}>Δοκίμασε με δείγμα <ArrowRight size={16}/></a>}</div>}
            <a className="iai-work-link" href={data.urls.index}>Όλα τα τιμολόγια <ChevronRight size={17}/></a>
        </section>
    </>;
}
function UploadPicker() {
    const input=useRef(null), [files,setFiles]=useState([]), [error,setError]=useState(''), [busy,setBusy]=useState(false), [drag,setDrag]=useState(false);
    useEffect(()=>{
        const form=input.current.form;
        const submitted=()=>setBusy(true);
        const shown=()=>setBusy(false);
        form.addEventListener('submit',submitted); window.addEventListener('pageshow',shown);
        return ()=>{form.removeEventListener('submit',submitted);window.removeEventListener('pageshow',shown);};
    },[]);
    function replace(list) {
        const accepted=list.filter(f=>/\.(pdf|jpe?g|png)$/i.test(f.name)&&f.size<=10*1024*1024&&f.size>0);
        const transfer=new DataTransfer();
        accepted.forEach(f=>transfer.items.add(f)); input.current.files=transfer.files;
        setFiles(accepted);
        setError(accepted.length===list.length?'':'Ορισμένα αρχεία απορρίφθηκαν. Δέχεται μόνο PDF, JPG και PNG, έως 10 MB ανά αρχείο.');
    }
    return <>
        <input ref={input} className="iai-sr" tabIndex={-1} aria-label="Αρχεία τιμολογίων" type="file" name="invoice_files[]" accept=".pdf,.jpg,.jpeg,.png" multiple required onChange={e=>replace(Array.from(e.target.files))}/>
        <button type="button" className={'iai-upload-zone '+(drag?'is-drag':'')} onClick={()=>input.current.click()} disabled={busy}
            onDragOver={e=>{e.preventDefault();if(!busy)setDrag(true);}} onDragLeave={()=>setDrag(false)}
            onDrop={e=>{e.preventDefault();setDrag(false);if(!busy)replace(Array.from(e.dataTransfer.files));}}>
            <span><Upload size={23}/></span><strong>Επίλεξε αρχεία ή σύρε τα εδώ</strong><small>PDF, JPG ή PNG · έως 10 MB ανά αρχείο</small>
        </button>
        {error&&<p className="iai-alert" role="alert">{error}</p>}
        <ul className="iai-filelist" aria-label="Επιλεγμένα αρχεία">{files.map((file,i)=><li key={i}><FileText size={18}/><span>{file.name}</span><small>{(file.size/1024).toFixed(1)} KB</small><button type="button" aria-label={'Αφαίρεση '+file.name} disabled={busy} onClick={()=>replace(files.filter((_,index)=>index!==i))}><X size={17}/></button></li>)}</ul>
        <button type="submit" className="iai-work-primary" disabled={files.length===0||busy}><Sparkles size={17}/>{busy?'Επεξεργασία…':'Εξαγωγή δεδομένων'}</button>
        {busy&&<p role="status">Περιμένουμε το αποτέλεσμα. Μην κλείσεις αυτή τη σελίδα.</p>}
    </>;
}

for (const node of document.querySelectorAll('[data-invoiceai-workspace]')) {
    const data=JSON.parse(node.querySelector('script[type="application/json"]').textContent);
    createRoot(node).render(<Workspace data={data}/>);
}
for (const node of document.querySelectorAll('[data-invoiceai-upload]')) createRoot(node).render(<UploadPicker/>);

function SoftoneSend({ data }) {
    const [ready,setReady] = useState(false);
    const [busy,setBusy] = useState(false);
    const [confirmed,setConfirmed] = useState(false);
    const box = useRef(null);
    const assess = () => setReady(Boolean(box.current?.form?.checkValidity()));
    useEffect(() => {
        const form=box.current.form;
        const submitting=()=>setBusy(true);
        const shown=()=>{setBusy(false);assess();};
        form.addEventListener('submit',submitting);
        window.addEventListener('pageshow',shown);
        assess();
        return ()=>{form.removeEventListener('submit',submitting);window.removeEventListener('pageshow',shown);};
    },[]);
    const idField = (name, value, label) => <label>{label}<input type="number" name={name} defaultValue={typeof value==='number'||typeof value==='string'?value:''} min="1" max="2147483647" step="1" inputMode="numeric" required onInput={assess}/></label>;
    return <div onChange={assess}>
        <p>Αντιστοίχισε τον προμηθευτή και τις γραμμές με τους κωδικούς SoftOne. Πριν την πραγματική αποστολή ελέγχονται το ΑΦΜ και τα σύνολα.</p>
        {idField('supplier_id',data.previous?.supplier || (data.demo?4201:''),'Προμηθευτής SoftOne (ID)')}
        <fieldset><legend>Αντιστοίχιση γραμμών</legend>
            {data.lines.map((line,i)=><div className="iai-erp-line" key={line.id}>
                <span>{i+1}. {line.description}</span>
                <label>Τύπος
                    <select name={'lines['+line.id+'][type]'} defaultValue={data.previous?.lines?.[line.id]?.type || 'service'} required>
                        <option value="service">Υπηρεσία</option>
                        {data.warehouse&&<option value="item">Είδος</option>}
                    </select>
                </label>
                {idField('lines['+line.id+'][id]',data.previous?.lines?.[line.id]?.id || (data.demo?8401+i:''),'Κωδικός είδους / υπηρεσίας (ID)')}
            </div>)}
        </fieldset>
        <div className="iai-erp-check"><label><input ref={box} type="checkbox" name="confirmed" value="1" required checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/> Έλεγξα τον προμηθευτή, τις γραμμές και τα σύνολα.</label></div>
        <button type="submit" className="iai-work-primary" disabled={!ready||!confirmed||busy}>
            <ArrowRight size={16}/> {busy?'Γίνεται έλεγχος και αποστολή…':'Αποστολή στο SoftOne'}
        </button>
        {busy&&<p role="status">Περίμενε την επιβεβαίωση. Μην υποβάλεις ξανά.</p>}
    </div>;
}
for (const node of document.querySelectorAll('[data-invoiceai-softone]')) {
    const data=JSON.parse(node.querySelector('script[type="application/json"]').textContent);
    createRoot(node).render(<SoftoneSend data={data}/>);
}

mountWorkspaceNav();
mountBilling();
mountBillingDetails();
