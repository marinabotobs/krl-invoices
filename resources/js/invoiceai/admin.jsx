import React from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowLeft, ArrowRight, Building2, ChevronLeft, ChevronRight, CreditCard, Plus, Search, Users } from 'lucide-react';

const greek = new Intl.NumberFormat('el-GR');
const roles = {owner:'Ιδιοκτήτης', admin:'Διαχειριστής', member:'Μέλος'};

function Navigation({links}) {
    return links.overview && <a className="iai-admin-back" href={links.overview}><ArrowLeft size={16} aria-hidden="true"/>Επισκόπηση διαχείρισης</a>;
}

function Overview({data}) {
    return <article className="iai-directory iai-admin-overview">
        <header className="iai-directory-heading"><div><h1>Επισκόπηση διαχείρισης</h1><p>Διαχείριση των λογαριασμών και των ρυθμίσεων της πλατφόρμας InvoiceAI.</p></div></header>
        <div className="iai-admin-overview-grid">
            <section className="iai-directory-panel" aria-labelledby="office-admin-directory">
                <header className="iai-directory-panel-head"><h2 id="office-admin-directory">Λογαριασμοί</h2></header>
                <a className="iai-admin-hub-row" href={data.links.companies}>
                    <Building2 size={20} aria-hidden="true"/>
                    <span><strong>Εταιρείες</strong><small>{greek.format(data.active)} ενεργές από {greek.format(data.companies)} συνολικά</small></span>
                    <ArrowRight size={17} aria-hidden="true"/>
                </a>
                <a className="iai-admin-hub-row" href={data.links.users}>
                    <Users size={20} aria-hidden="true"/>
                    <span><strong>Χρήστες</strong><small>{greek.format(data.users)} λογαριασμοί · ρόλοι και δικαιώματα</small></span>
                    <ArrowRight size={17} aria-hidden="true"/>
                </a>
            </section>
            <section className="iai-directory-panel" aria-labelledby="office-admin-billing">
                <header className="iai-directory-panel-head"><h2 id="office-admin-billing">Ρυθμίσεις πλατφόρμας</h2></header>
                <a className="iai-admin-hub-row" href={data.links.stripe}>
                    <CreditCard size={20} aria-hidden="true"/>
                    <span><strong>Ρυθμίσεις Stripe</strong><small>Σύνδεση πληρωμών και πακέτα</small></span>
                    <ArrowRight size={17} aria-hidden="true"/>
                </a>
            </section>
        </div>
    </article>;
}

function PageFooter({page, label}) {
    return page.last > 1 && <footer className="iai-directory-footer">
        <span>Σελίδα {greek.format(page.number)} από {greek.format(page.last)}</span>
        <nav aria-label={label}>
            {page.previous && <a href={page.previous} rel="prev"><ChevronLeft size={16} aria-hidden="true"/>Προηγούμενη</a>}
            {page.next && <a href={page.next} rel="next">Επόμενη<ChevronRight size={16} aria-hidden="true"/></a>}
        </nav>
    </footer>;
}
function Cell({label, children, actions = false}) {
    return <td role="cell" className={actions ? 'iai-directory-actions' : undefined}>
        {!actions && <span className="iai-directory-mobile" aria-hidden="true">{label}</span>}
        {children}
    </td>;
}
function DirectoryTable({columns, label, rows, row, icon: Icon, empty}) {
    if (!rows.length) return <div className="iai-directory-empty"><Icon size={20} aria-hidden="true"/><strong>{empty}</strong></div>;
    return <table className="iai-directory-table" role="table" aria-labelledby={label}>
        <thead role="rowgroup"><tr role="row">{columns.map(column => <th scope="col" role="columnheader" key={column}>{column}</th>)}</tr></thead>
        <tbody role="rowgroup">{rows.map(item => <tr role="row" key={item.id}>{row(item)}</tr>)}</tbody>
    </table>;
}
function Companies({data}) {
    return <article className="iai-directory">
        <Navigation links={data.links}/>
        <header className="iai-directory-heading">
            <div><h1>Εταιρείες</h1><p>Δες τις εταιρείες του InvoiceAI και διαχειρίσου τους χώρους εργασίας τους.</p></div>
            <div className="iai-directory-tools">
                <a className="iai-work-secondary" href={data.links.create}>Γρήγορη δημιουργία</a>
                <a className="iai-work-primary" href={data.links.wizard}><Plus size={17} aria-hidden="true"/>Δημιουργία με οδηγό</a>
            </div>
        </header>
        <section className="iai-directory-panel" aria-labelledby="admin-companies-list">
            <header className="iai-directory-panel-head"><h2 id="admin-companies-list">Κατάλογος εταιρειών</h2>
                <span>{greek.format(data.page.total)} {data.page.total === 1 ? 'εταιρεία':'εταιρείες'}</span>
            </header>
            <form action={data.index} method="get" role="search" className="iai-directory-filters iai-admin-company-filters">
                <label>Αναζήτηση εταιρείας<input type="search" name="search" maxLength={160} placeholder="Επωνυμία, email ή ΑΦΜ" defaultValue={data.search}/></label>
                <div className="iai-directory-filter-actions">
                    <button className="iai-work-primary" type="submit"><Search size={16} aria-hidden="true"/>Αναζήτηση</button>
                    {data.search && <a href={data.index}>Καθαρισμός</a>}
                </div>
            </form>
            <DirectoryTable label="admin-companies-list" icon={Building2} columns={['Εταιρεία','Χρήστες','Τιμολόγια','Κατάσταση','Δημιουργία','Ενέργειες']}
                rows={data.rows} empty={data.search ? 'Δεν βρέθηκαν εταιρείες με αυτή την αναζήτηση.' : 'Δεν βρέθηκαν εταιρείες.'} row={company => <>
                    <th scope="row" role="rowheader"><a className="iai-directory-name" href={company.show}>{company.name}</a>
                        {company.email && <span className="iai-directory-meta">{company.email}</span>}
                        <span className="iai-directory-meta">{company.type === 'accounting' ? 'Λογιστικό γραφείο' : 'Επιχείρηση'}</span>
                    </th>
                    <Cell label="Χρήστες"><a className="iai-directory-count" href={company.users} aria-label={'Χρήστες: '+company.name}>{greek.format(company.userCount)}</a></Cell>
                    <Cell label="Τιμολόγια"><span className="iai-directory-numeric">{greek.format(company.invoiceCount)}</span></Cell>
                    <Cell label="Κατάσταση"><span className={'iai-directory-chip'+(company.active?' iai-directory-chip--active':'')}>{company.active ? 'Ενεργή' : 'Ανενεργή'}</span></Cell>
                    <Cell label="Δημιουργία"><span className="iai-directory-numeric">{company.date}</span></Cell>
                    <Cell actions><a className="iai-work-secondary" href={company.edit} aria-label={'Επεξεργασία: '+company.name}>Επεξεργασία</a></Cell>
                </>}/>
            <PageFooter page={data.page} label="Σελίδες εταιρειών"/>
        </section>
    </article>;
}

function UserFilters({data}) {
    const filters = data.filters;
    const hasFilters = Object.values(filters).some(value => value !== '' && value !== null);
    return <form action={data.index} method="get" role="search" aria-label="Φίλτρα χρηστών" className="iai-directory-filters">
        <label>Αναζήτηση<input type="search" name="search" maxLength={160} placeholder="Όνομα ή email" defaultValue={filters.search ?? ''}/></label>
        <label>Εταιρεία<select name="company_id" defaultValue={filters.company_id ?? ''}>
            <option value="">Όλες οι εταιρείες</option>{data.companies.map(company => <option key={company.id} value={company.id}>{company.name}</option>)}
        </select></label>
        <label>Ρόλος<select name="role" defaultValue={filters.role ?? ''}>
            <option value="">Όλοι οι ρόλοι</option>{Object.entries(roles).map(([key,label]) => <option key={key} value={key}>{label}</option>)}
        </select></label>
        <label>Super Admin<select name="is_super_admin" defaultValue={filters.is_super_admin ?? ''}>
            <option value="">Όλοι</option><option value="1">Ναι</option><option value="0">Όχι</option>
        </select></label>
        <div className="iai-directory-filter-actions"><button className="iai-work-primary" type="submit"><Search size={16} aria-hidden="true"/>Φιλτράρισμα</button>
            {hasFilters && <a href={data.index}>Καθαρισμός</a>}
        </div>
    </form>;
}
function UserDirectory({data}) {
    const hasFilters = Object.values(data.filters).some(value => value !== '' && value !== null);
    return <article className="iai-directory">
        <Navigation links={data.links}/>
        <header className="iai-directory-heading"><div><h1>Χρήστες</h1><p>Βρες λογαριασμούς ανά εταιρεία, ρόλο ή δικαιώματα.</p></div></header>
        <section className="iai-directory-panel" aria-labelledby="admin-users-list">
            <header className="iai-directory-panel-head"><h2 id="admin-users-list">Κατάλογος χρηστών</h2>
                <span>{greek.format(data.page.total)} {data.page.total === 1 ? 'χρήστης' : 'χρήστες'}</span>
            </header>
            <UserFilters data={data}/>
            <DirectoryTable label="admin-users-list" icon={Users} columns={['Χρήστης','Εταιρεία','Ρόλος','Δημιουργία','Ενέργειες']}
                rows={data.rows} empty={hasFilters ? 'Δεν βρέθηκαν χρήστες με αυτά τα φίλτρα.' : 'Δεν βρέθηκαν χρήστες.'} row={user => <>
                    <th scope="row" role="rowheader"><strong className="iai-directory-name">{user.name}</strong><span className="iai-directory-meta">{user.email}</span></th>
                    <Cell label="Εταιρεία">{user.company ? <a href={user.company}>{user.companyName}</a> : <span className="iai-directory-muted">Χωρίς εταιρεία</span>}</Cell>
                    <Cell label="Ρόλος"><div className="iai-directory-chips">
                        <span className="iai-directory-chip">{user.role}</span>{user.super && <span className="iai-directory-chip iai-directory-chip--privilege">Super Admin</span>}
                    </div></Cell>
                    <Cell label="Δημιουργία"><span className="iai-directory-numeric">{user.date}</span></Cell>
                    <Cell actions><a className="iai-work-secondary" href={user.edit} aria-label={'Επεξεργασία: '+user.name}>Επεξεργασία</a>
                        {user.impersonate && <details className="iai-directory-alternate">
                            <summary>Σύνδεση ως χρήστης</summary><form action={user.impersonate} method="post">
                                <input name="_token" type="hidden" value={data.token}/>
                                <button className="iai-work-secondary" type="submit" aria-label={'Συνέχεια ως '+user.name}>Συνέχεια</button>
                            </form>
                        </details>}
                    </Cell>
                </>}/>
            <PageFooter page={data.page} label="Σελίδες χρηστών"/>
        </section>
    </article>;
}

export function mountAdmin() {
    const views = {overview:Overview, companies:Companies, users:UserDirectory};
    for (const node of document.querySelectorAll('[data-invoiceai-admin]')) {
        const data = JSON.parse(node.querySelector('script[type="application/json"]').textContent);
        const View = views[data.view];
        if (View) createRoot(node).render(<div data-admin-react={data.view}><View data={data}/></div>);
    }
}
