import React, { useEffect, useRef, useState } from 'react';
import { ArrowRight, FileText, ScanLine, Upload, X } from 'lucide-react';

const maxBytes = 10 * 1024 * 1024;
const fileSize = n => new Intl.NumberFormat('el-GR', {maximumFractionDigits: 1})
    .format(n >= 1024 * 1024 ? n / (1024 * 1024) : n / 1024) + (n >= 1024 * 1024 ? ' MB' : ' KB');

export default function UploadPicker({mode}) {
    const input = useRef(null), choose = useRef(null), submitting = useRef(false);
    const [files, setFiles] = useState([]), [error, setError] = useState('');
    const [busy, setBusy] = useState(false), [drag, setDrag] = useState(false);
    const single = mode === 'local';

    useEffect(() => {
        const form = input.current.form;
        const submitted = event => {
            if (submitting.current) { event.preventDefault(); return; }
            submitting.current = true;
            setBusy(true);
        };
        const restore = () => {
            submitting.current = false;
            setFiles(Array.from(input.current.files));
            setBusy(false);
        };
        form.addEventListener('submit', submitted);
        window.addEventListener('pageshow', restore);
        return () => { form.removeEventListener('submit', submitted); window.removeEventListener('pageshow', restore); };
    }, []);

    function replace(list) {
        const valid = list.every(file => /\.(pdf|jpe?g|png)$/i.test(file.name) && file.size > 0 && file.size <= maxBytes);
        let accepted = list;
        if (single && list.length > 1) {
            accepted = [];
            setError('Η τοπική ανάγνωση δέχεται ένα αρχείο τη φορά. Επίλεξε ένα PDF ή μία εικόνα.');
        } else if (!valid) {
            accepted = [];
            setError('Επίλεξε μόνο PDF, JPG ή PNG, έως 10 MB το καθένα. Τα κενά αρχεία δεν υποστηρίζονται.');
        } else {
            setError('');
        }
        const transfer = new DataTransfer();
        accepted.forEach(file => transfer.items.add(file));
        input.current.files = transfer.files;
        setFiles(accepted);
    }

    return <div className="iai-upload-picker" aria-busy={busy}>
        <input ref={input} hidden aria-label="Αρχεία τιμολογίων" type="file" name="invoice_files[]"
            accept=".pdf,.jpg,.jpeg,.png" multiple={!single} onChange={event => replace(Array.from(event.target.files))}/>
        <button ref={choose} type="button" className={'iai-upload-zone ' + (drag ? 'is-drag' : '')}
            onClick={() => input.current.click()} disabled={busy}
            onDragOver={event => {event.preventDefault(); if (!busy) setDrag(true);}}
            onDragLeave={event => {if (!event.currentTarget.contains(event.relatedTarget)) setDrag(false);}}
            onDrop={event => {event.preventDefault(); setDrag(false); if (!busy) replace(Array.from(event.dataTransfer.files));}}>
            <span><Upload size={23} aria-hidden="true"/></span>
            <strong>{files.length ? (single ? 'Αλλαγή αρχείου' : 'Αλλαγή αρχείων') : (single ? 'Επίλεξε τιμολόγιο' : 'Επίλεξε τιμολόγια')}</strong>
            <small>ή σύρε εδώ · PDF, JPG, PNG · έως 10 MB {single ? '' : 'ανά αρχείο'}</small>
        </button>
        {error && <p className="iai-alert" role="alert">{error}</p>}
        <p className="iai-sr" role="status">{files.length === 1 ? 'Επιλέχθηκε ένα αρχείο.' : files.length > 1 ? `Επιλέχθηκαν ${files.length} αρχεία.` : ''}</p>
        {files.length > 0 && <ul className="iai-filelist" aria-label="Επιλεγμένα αρχεία">
            {files.map((file, i) => <li key={i}><FileText size={18} aria-hidden="true"/>
                <span>{file.name}</span><small>{fileSize(file.size)}</small>
                <button type="button" aria-label={'Αφαίρεση ' + file.name} disabled={busy} onClick={() => {
                    replace(files.filter((_, index) => index !== i)); choose.current.focus();
                }}><X size={17} aria-hidden="true"/></button></li>)}
        </ul>}
        <div className="iai-upload-action">
            <button type="submit" className="iai-work-primary" disabled={files.length === 0 || busy}>
                <ScanLine size={17} aria-hidden="true"/>{busy ? 'Ανάγνωση σε εξέλιξη…' : 'Ανάλυση τιμολογίου'}{!busy && <ArrowRight size={15} aria-hidden="true"/>}
            </button>
            <span>{single ? 'Δεν γίνεται αυτόματη αποστολή στο SoftOne.' : 'Έλεγξε τα στοιχεία πριν τα χρησιμοποιήσεις.'}</span>
        </div>
        {busy && <p role="status" className="iai-upload-busy">Γίνεται ανάγνωση του αρχείου. Για άγνωστες μορφές μπορεί να χρειαστεί περισσότερο.</p>}
    </div>;
}
