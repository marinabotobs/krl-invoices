import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Building2, Code2, CreditCard, Database, FileText, House, KeyRound, Layers, LogOut, Menu, MessageCircle, Upload, UserRound, X } from 'lucide-react';

const icons = {building:Building2, code:Code2, card:CreditCard, db:Database, file:FileText, home:House, key:KeyRound, layers:Layers, message:MessageCircle, upload:Upload, user:UserRound};
function WorkspaceNavigation({data}) {
    const [expanded,setExpanded] = useState(false);
    const toggle=useRef(null);
    const nav=useRef(null);
    useEffect(() => {
        const onKey = e => {
            if (e.key === 'Escape' && expanded && nav.current?.contains(document.activeElement)) {
                setExpanded(false);
                toggle.current?.focus();
            }
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    },[expanded]);
    return <>
        <button ref={toggle} type="button" className="iai-nav-toggle" aria-controls="iai-nav-menu" aria-expanded={expanded} onClick={()=>setExpanded(x=>!x)}>{expanded?<X size={18}/>:<Menu size={18}/>} Μενού</button>
        <div ref={nav} id="iai-nav-menu" className={'iai-nav-body iai-nav-enhanced'+(expanded?' iai-nav-open':'')}>
            <nav aria-label="Χώρος εργασίας">
                {data.groups.map(group => <section key={group.name}>
                    <h2>{group.name}</h2>
                    {group.items.map(item => {
                        const Icon=icons[item.icon]||FileText;
                        return <a key={item.url} href={item.url} aria-current={item.current?'page':undefined}><Icon aria-hidden="true" size={16}/><span>{item.label}</span></a>;
                    })}
                </section>)}
            </nav>
            <form method="post" action={data.logout} className="iai-nav-user">
                <input type="hidden" name="_token" value={data.token}/>
                <span title={data.name}>{data.name}</span>
                <button type="submit"><LogOut size={15} aria-hidden="true"/> Αποσύνδεση</button>
            </form>
        </div>
    </>;
}
export function mountWorkspaceNav() {
    for (const node of document.querySelectorAll('[data-invoiceai-navigation]')) {
        const data=JSON.parse(node.querySelector('script[type="application/json"]').textContent);
        createRoot(node).render(<WorkspaceNavigation data={data}/>);
    }
}

function BillingAction({url,token,question,children}) {
    return <form method="post" action={url} onSubmit={e=>{if(question&&!window.confirm(question))e.preventDefault();}}>
        <input type="hidden" name="_token" value={token}/>
        <button type="submit" className={'iai-work-secondary'+(question?' iai-work-danger':'')}>{children}</button>
    </form>;
}
function BillingWorkspace({data}) {
    const used=Number(data.usage?.used||0);
    const limit=Number(data.usage?.limit||0);
    const amount=n=>new Intl.NumberFormat('el-GR').format(n);
    return <>
        <div className="iai-billing-grid">
            <article className="iai-work-panel iai-bill">
                <div className="iai-bill-heading"><CreditCard size={19} aria-hidden="true"/><h2>Τρέχον πακέτο</h2></div>
                {data.plan ? <>
                    <h3>{data.plan.name}</h3>
                    <p className="iai-bill-value">{data.plan.price}<small> / μήνα</small></p>
                    {data.vat&&<p>{data.vat}</p>}
                    {data.status&&<p><strong>{data.status}</strong>{data.periodEnd&&<> · {data.resumeUrl?'Λήγει':'Τρέχουσα περίοδος έως'} {data.periodEnd}</>}</p>}
                    <div className="iai-bill-actions">
                        <a className="iai-work-primary" href={data.plansUrl}>Αλλαγή πακέτου</a>
                        {data.resumeUrl&&<BillingAction url={data.resumeUrl} token={data.csrf}>Επανενεργοποίηση</BillingAction>}
                        {data.cancelUrl&&<BillingAction url={data.cancelUrl} token={data.csrf} question="Να ακυρωθεί η συνδρομή στο τέλος της τρέχουσας περιόδου χρέωσης;">Ακύρωση συνδρομής</BillingAction>}
                    </div>
                </>:<>
                    <p className="iai-bill-empty">Δεν έχετε ενεργή συνδρομή.</p>
                    <div className="iai-bill-actions"><a className="iai-work-primary" href={data.plansUrl}>Προβολή πακέτων</a></div>
                </>}
            </article>
            <article className="iai-work-panel iai-bill">
                <div className="iai-bill-heading"><Layers size={19} aria-hidden="true"/><h2>Χρήση τρέχοντος μήνα</h2></div>
                {data.usage ? <>
                    <p className="iai-bill-value">{amount(used)}<small> / {amount(limit)} τιμολόγια</small></p>
                    {limit>0 && <progress aria-label="Χρήση τρέχοντος μήνα" value={Math.min(used,limit)} max={limit}/>}
                    <p>Απομένουν {amount(data.usage.remaining)} τιμολόγια αυτόν τον μήνα.</p>
                    {data.usage.percentage>=80 && <p className="iai-alert iai-alert--warning">{data.usage.percentage>=100?'Φτάσατε το όριο του πακέτου.':'Πλησιάζετε το όριο του πακέτου.'} <a href={data.plansUrl}>Δείτε τα πακέτα</a>.</p>}
                </> : <p className="iai-bill-empty">Η μηνιαία χρήση εμφανίζεται όταν ενεργοποιηθεί συνδρομή. Η δωρεάν δοκιμή μετρά ξεχωριστά.</p>}
            </article>
        </div>
        <section className="iai-work-panel iai-bill">
            <div className="iai-bill-heading"><FileText size={19} aria-hidden="true"/><h2>Πληρωμές και παραστατικά</h2></div>
            <div className="iai-bill-actions">
                <a className="iai-work-secondary" href={data.historyUrl}>Ιστορικό πληρωμών</a>
                {data.portalUrl ? <a className="iai-work-secondary" href={data.portalUrl}>Αλλαγή τρόπου πληρωμής</a>
                    : <button type="button" className="iai-work-secondary" disabled>Αλλαγή τρόπου πληρωμής</button>}
            </div>
        </section>
    </>;
}
export function mountBilling() {
    for (const node of document.querySelectorAll('[data-invoiceai-billing]')) {
        const data=JSON.parse(node.querySelector('script[type="application/json"]').textContent);
        createRoot(node).render(<BillingWorkspace data={data}/>);
    }
}

function Plans({data}) {
    const labels={subscribe:'Εγγραφή',upgrade:'Αναβάθμιση',downgrade:'Υποβάθμιση'};
    return <>
        {!data.hasCompany&&<p className="iai-alert iai-alert--warning">Ο λογαριασμός σας πρέπει να συνδεθεί με εταιρεία πριν επιλέξετε πακέτο.</p>}
        <div className="iai-plan-grid">{data.plans.map(plan=><article key={plan.id} className={'iai-work-panel iai-bill'+(plan.active?' iai-plan-current':'')}>
            <div className="iai-bill-heading"><Layers size={18} aria-hidden="true"/><h2>{plan.name}</h2></div>
            <p className="iai-bill-value">{plan.price}<small> / μήνα</small></p>
            {data.vat&&<p>{data.vat}</p>}
            <ul><li>{new Intl.NumberFormat('el-GR').format(plan.limit)} τιμολόγια / μήνα</li><li>Εξαγωγή με τεχνητή νοημοσύνη</li><li>Πρόσβαση στο REST API</li><li>Υποστήριξη μέσω email</li></ul>
            {plan.action ? <form method="post" action={plan.url} onSubmit={e=>{
                const question=plan.action==='upgrade'?'Η αναβάθμιση ισχύει άμεσα με αναλογική χρέωση. Να συνεχίσετε;':plan.action==='downgrade'?'Τα νέα όρια ισχύουν αμέσως και η νέα τιμή από την επόμενη περίοδο, χωρίς επιστροφή για την τρέχουσα. Να συνεχίσετε;':null;
                if(question&&!window.confirm(question))e.preventDefault();
            }}>
                <input type="hidden" name="_token" value={data.csrf}/><input type="hidden" name="plan_id" value={plan.id}/>
                <button type="submit" className="iai-work-primary">{labels[plan.action]}</button>
            </form>:<button type="button" className="iai-work-secondary" disabled>{plan.active?'Τρέχον πακέτο':'Εγγραφή'}</button>}
        </article>)}</div>
    </>;
}
function PaymentHistory({data}) {
    return <section className="iai-work-panel iai-bill">
        {data.length>0?<div className="iai-scroll"><table><thead><tr><th>Ημερομηνία</th><th>Περιγραφή</th><th>Ποσό</th><th>Κατάσταση</th><th>Αρχείο</th></tr></thead>
            <tbody>{data.map((payment,i)=><tr key={i}><td>{payment.date}</td><td>{payment.label}</td><td>{payment.amount}</td><td>{payment.status}</td><td>{payment.pdf?<a href={payment.pdf} rel="noopener" target="_blank" aria-label={'Λήψη PDF για '+payment.date}>PDF</a>:'—'}</td></tr>)}</tbody>
        </table></div>:<div className="iai-work-empty"><FileText size={28} aria-hidden="true"/><h2>Δεν βρέθηκαν πληρωμές</h2><p>Τα παραστατικά της συνδρομής σας θα εμφανιστούν εδώ μετά την πρώτη πληρωμή.</p></div>}
    </section>;
}
export function mountBillingDetails() {
    for (const [selector,Component] of [['[data-invoiceai-plans]',Plans],['[data-invoiceai-billing-history]',PaymentHistory]]) {
        for (const node of document.querySelectorAll(selector)) {
            const data=JSON.parse(node.querySelector('script[type="application/json"]').textContent);
            createRoot(node).render(<Component data={data}/>);
        }
    }
}
