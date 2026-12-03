import React from 'react';
import { createRoot } from 'react-dom/client';

function StripeAdmin({ data }) {
    const {links,csrf} = data;
    const token = <input type="hidden" name="_token" value={csrf}/>;
    const ready = data.hasPublic && data.hasSecret;
    const field = (id,text,saved,placeholder,secret,required=false) =>
        <label htmlFor={id}>{text}
            <input id={id} name={id} type={secret?'password':'text'}
                autoComplete={secret?'new-password':'off'} autoCapitalize="none" spellCheck={false}
                maxLength={255} required={required && !saved}
                placeholder={saved?'Αποθηκευμένο · άφησέ το κενό για να παραμείνει':placeholder}/>
        </label>;
    return <article className="iai-directory" data-admin-react="stripe">
        <header className="iai-directory-heading">
            <div><h1>Ρυθμίσεις Stripe</h1><p>Διαπιστευτήρια, webhook και έλεγχος σύνδεσης.</p></div>
            <a className="iai-work-link" href={links.plans}>Πακέτα και τιμές →</a>
        </header>
        {data.errors.length>0&&<ul className="iai-alert" role="alert">{data.errors.map((error,i)=><li key={i}>{error}</li>)}</ul>}
        <div className="iai-upload-layout">
            <section className="iai-work-panel">
                <form className="iai-erp-form" method="post" action={links.save}>
                    {token}
                    <h2>Κλειδιά API</h2>
                    <p>Χρησιμοποίησε κλειδιά από το ίδιο περιβάλλον. Τα μυστικά αποθηκεύονται κρυπτογραφημένα και δεν εμφανίζονται ξανά.</p>
                    {field('stripe_publishable_key','Δημοσιεύσιμο κλειδί',data.hasPublic,'pk_test_…',false,true)}
                    {field('stripe_secret_key','Μυστικό κλειδί',data.hasSecret,'sk_test_… ή rk_test_…',true,true)}
                    {data.hasWebhook&&<label htmlFor="stripe_webhook_action">Χειρισμός μυστικού webhook
                        <select id="stripe_webhook_action" name="stripe_webhook_action" defaultValue="">
                            <option value="">Επίλεξε ενέργεια αν αλλάζεις κλειδιά API</option>
                            <option value="keep">Διατήρηση για τον ίδιο λογαριασμό και περιβάλλον</option>
                            <option value="replace">Αντικατάσταση με νέο μυστικό</option>
                        </select>
                    </label>}
                    {field('stripe_webhook_secret','Μυστικό υπογραφής webhook',false,data.hasWebhook?'Άφησέ το κενό αν δεν το αντικαθιστάς':'whsec_…',true)}
                    <p>Για αλλαγή λογαριασμού, περιβάλλοντος ή endpoint, χρησιμοποίησε το νέο μυστικό webhook. Η αλλαγή περιβάλλοντος δεν διατηρεί το παλιό μυστικό.</p>
                    <button className="iai-work-primary" type="submit">Αποθήκευση ρυθμίσεων</button>
                </form>
            </section>
            <aside className="iai-work-panel iai-upload-help">
                <h2>Κατάσταση σύνδεσης</h2>
                <p className={data.verified?'iai-alert iai-alert--ok':'iai-review-note'}>
                    {data.verified?'Σύνδεση επιβεβαιωμένη':ready?'Εκκρεμεί έλεγχος σύνδεσης':'Δεν έχουν οριστεί κλειδιά'}
                </p>
                {data.mode&&<p>{data.mode==='live'?'Περιβάλλον: παραγωγή (live)':'Περιβάλλον: δοκιμές (test)'}</p>}
                {data.account&&<p>{data.account}</p>}
                {data.accountId&&<p><code>{data.accountId}</code></p>}
                <form method="post" action={links.test} className="iai-erp-test">
                    {token}
                    <button className="iai-work-primary" type="submit" disabled={!ready}>Έλεγχος σύνδεσης</button>
                </form>
                <p>Ο έλεγχος δεν δημιουργεί χρέωση. Οι πληρωμένες εγγραφές χρειάζονται ξεχωριστή δοκιμή πριν την παραγωγή.</p>
                {links.oauth&&<p><a className="iai-work-link" href={links.oauth}>Σύνδεση με Stripe Connect →</a></p>}
                <h3>Webhook Stripe</h3>
                <p>{data.hasWebhook?'Έχει οριστεί μυστικό υπογραφής.':'Δεν έχει οριστεί μυστικό υπογραφής.'}</p>
                <label htmlFor="stripe-webhook-url">Διεύθυνση webhook για αυτό το περιβάλλον</label>
                <input id="stripe-webhook-url" readOnly value={links.webhook} style={{width:'100%'}}/>
                {ready&&<details className="iai-erp-test">
                    <summary>Αποσύνδεση Stripe</summary>
                    <p>Θα διαγραφούν τα αποθηκευμένα διαπιστευτήρια του InvoiceAI. Δεν αλλάζει ο λογαριασμός Stripe.</p>
                    <form method="post" action={links.disconnect} className="iai-erp-form">
                        {token}<input type="hidden" name="_method" value="DELETE"/>
                        <label className="iai-erp-check"><span><input type="checkbox" name="confirm_disconnect" value="1" required/> Επιβεβαιώνω την αποσύνδεση</span></label>
                        <button className="iai-work-primary" type="submit">Αποσύνδεση</button>
                    </form>
                </details>}
            </aside>
        </div>
    </article>;
}

export function mountStripeAdmin() {
    for (const element of document.querySelectorAll('[data-invoiceai-stripe-settings]')) {
        const data = JSON.parse(element.querySelector('script[type="application/json"]').textContent);
        createRoot(element).render(<StripeAdmin data={data}/>);
    }
}
