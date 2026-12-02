import { useEffect, useState } from 'react';
import {
  Activity, ArrowDownToLine, ArrowRight, BadgeCheck, Bell, BookOpen,
  CalendarDays, Check, ChevronDown, CircleDollarSign, ClipboardCheck, Clock3,
  FilePlus2, FileText, GraduationCap, LayoutDashboard, LogOut, Menu, Plus,
  Search, Settings2, ShieldCheck, SlidersHorizontal, UserRound, Users, X,
} from 'lucide-react';
import { API_BASE_URL, api, apiDelete, apiGet, apiPost, apiPut } from './api.js';

const NAV_ITEMS = [
  { id: 'Dashboard', label: 'Overview', icon: LayoutDashboard, group: 'Workspace' },
  { id: 'Applicants', label: 'Applicants', icon: Users, group: 'Workspace' },
  { id: 'Assessments', label: 'Assessments', icon: ClipboardCheck, group: 'Admissions' },
  { id: 'Admissions', label: 'Offers', icon: BadgeCheck, group: 'Admissions' },
  { id: 'Payments', label: 'Payments', icon: CircleDollarSign, group: 'Admissions' },
  { id: 'Enrollment', label: 'Enrolled students', icon: GraduationCap, group: 'Admissions' },
  { id: 'WaitingList', label: 'Waiting list', icon: Clock3, group: 'Admissions' },
  { id: 'Classes', label: 'Classes & capacity', icon: BookOpen, group: 'Setup' },
  { id: 'Intakes', label: 'Intakes', icon: CalendarDays, group: 'Setup' },
  { id: 'Users', label: 'Staff accounts', icon: UserRound, group: 'Administration' },
  { id: 'AuditLog', label: 'Audit trail', icon: ShieldCheck, group: 'Administration' },
];

const PAGE_CONFIG = {
  Applicants: {
    endpoint: 'applicants.php', title: 'Applicants', subtitle: 'Review and manage applications across active intakes.',
    search: 'Search name or application number', add: 'Add applicant',
    columns: [['application_no', 'Application'], ['name', 'Applicant'], ['class_name', 'Class'], ['intake_name', 'Intake'], ['application_date', 'Applied'], ['status', 'Status']],
  },
  Assessments: {
    endpoint: 'assessments.php', title: 'Assessments', subtitle: 'Track candidate screening and assessment results.',
    search: 'Search applicant', add: 'Record assessment',
    columns: [['applicant', 'Applicant'], ['assessment_type', 'Assessment'], ['subject_or_area', 'Area'], ['score', 'Score'], ['assessment_date', 'Date'], ['assessor', 'Assessor']],
  },
  Admissions: {
    endpoint: 'offers.php', title: 'Admission offers', subtitle: 'Issue offers and follow applicant responses.',
    search: 'Search applicant or application', add: 'Create offer',
    columns: [['applicant', 'Applicant'], ['application_no', 'Application'], ['class_offered_name', 'Class offered'], ['offer_date', 'Offer date'], ['response_deadline', 'Deadline'], ['response', 'Response']],
  },
  Payments: {
    endpoint: 'payments.php', title: 'Payments', subtitle: 'Maintain the fee ledger and receipt history.',
    search: 'Search receipt or applicant', add: 'Record payment',
    columns: [['receipt_no', 'Receipt'], ['applicant', 'Applicant'], ['payment_type', 'Fee type'], ['amount', 'Amount'], ['payment_date', 'Date'], ['method', 'Method']],
  },
  Enrollment: {
    endpoint: 'enrolled_students.php', title: 'Enrolled students', subtitle: 'Official student register and class allocation.',
    search: 'Search student or admission number',
    columns: [['admission_no', 'Admission no.'], ['applicant', 'Student'], ['class_name', 'Class'], ['academic_year', 'Academic year'], ['enrolment_date', 'Enrolled']],
  },
  WaitingList: {
    endpoint: 'waiting_list.php', title: 'Waiting list', subtitle: 'Monitor applicants queued for available places.',
    search: 'Search applicant',
    columns: [['position', 'Position'], ['applicant', 'Applicant'], ['class_name', 'Class'], ['intake_name', 'Intake'], ['date_added', 'Added'], ['status', 'Status']],
  },
  Classes: {
    endpoint: 'classes.php', title: 'Classes & capacity', subtitle: 'Review school levels, streams, and seat availability.',
    search: 'Search class', add: 'Add class',
    columns: [['class_name', 'Class'], ['school_level', 'School level'], ['stream', 'Stream'], ['class_teacher', 'Class teacher'], ['capacity', 'Capacity']],
  },
  Intakes: {
    endpoint: 'intakes.php', title: 'Intakes', subtitle: 'Manage application windows and intake status.',
    search: 'Search intake', add: 'Create intake',
    columns: [['intake_name', 'Intake'], ['academic_year', 'Academic year'], ['term_name', 'Term'], ['opening_date', 'Opens'], ['closing_date', 'Closes'], ['status', 'Status']],
  },
  Users: {
    endpoint: 'users.php', title: 'Staff accounts', subtitle: 'Review system accounts and access roles.',
    search: 'Search staff member', add: 'Add staff member',
    columns: [['full_name', 'Name'], ['username', 'Username'], ['email', 'Email'], ['role', 'Role'], ['is_active', 'Account status'], ['last_login', 'Last sign in']],
  },
  AuditLog: {
    endpoint: 'audit_log.php', title: 'Audit trail', subtitle: 'A traceable record of activity across the system.',
    search: 'Search user, action, or details',
    columns: [['action_time', 'Time'], ['full_name', 'User'], ['action', 'Action'], ['table_affected', 'Record area'], ['details', 'Details']],
  },
};

const CREATE_FIELDS = {
  Applicants: [
    ['first_name', 'First name', 'text', true], ['last_name', 'Last name', 'text', true],
    ['date_of_birth', 'Date of birth', 'date', true], ['gender', 'Gender', 'select', true, ['Female', 'Male']],
    ['intake_id', 'Intake', 'select', true, 'intakes'], ['class_applied_id', 'Class applied for', 'select', true, 'classes'],
    ['previous_school', 'Previous school', 'text'], ['application_date', 'Application date', 'date', true],
  ],
  Assessments: [
    ['applicant_id', 'Applicant', 'select', true, 'applicants'], ['assessment_type', 'Assessment type', 'select', true, ['Written Test', 'Oral Interview', 'Practical', 'Readiness Screening']],
    ['assessment_date', 'Assessment date', 'date', true], ['subject_or_area', 'Subject or area', 'text'], ['score', 'Score', 'number'],
    ['max_score', 'Maximum score', 'number'], ['assessor', 'Assessor', 'text'], ['comments', 'Comments', 'text'],
  ],
  Admissions: [
    ['applicant_id', 'Applicant', 'select', true, 'applicants'], ['class_offered_id', 'Class offered', 'select', true, 'classes'],
    ['offer_date', 'Offer date', 'date', true], ['response_deadline', 'Response deadline', 'date', true],
  ],
  Payments: [
    ['applicant_id', 'Applicant', 'select', true, 'applicants'], ['payment_type', 'Fee type', 'select', true, ['Application Fee', 'Admission Fee', 'Assessment Fee']],
    ['amount', 'Amount (UGX)', 'number', true], ['payment_date', 'Payment date', 'date', true],
    ['receipt_no', 'Receipt number (optional)', 'text'], ['method', 'Payment method', 'select', true, ['Cash', 'Bank Deposit', 'Mobile Money', 'Cheque']],
  ],
  Classes: [
    ['class_name', 'Class name', 'text', true], ['school_level', 'School level', 'select', true, ['Nursery', 'Primary', 'Secondary']],
    ['stream', 'Stream', 'text'], ['class_teacher', 'Class teacher', 'text'], ['capacity', 'Capacity', 'number'],
  ],
  Intakes: [
    ['intake_name', 'Intake name', 'text', true], ['term_id', 'Term', 'select', true, 'terms'],
    ['opening_date', 'Opening date', 'date', true], ['closing_date', 'Closing date', 'date', true],
    ['status', 'Status', 'select', true, ['Planned', 'Open', 'Closed', 'Cancelled']],
  ],
  Users: [
    ['full_name', 'Full name', 'text', true], ['email', 'Email', 'email', true], ['username', 'Username', 'text', true],
    ['password', 'Temporary password', 'password', true], ['role', 'Role', 'select', true, ['Administrator', 'Registrar', 'Head Teacher', 'Assessor', 'Student']],
  ],
};

const API_NAMES = { Applicants: 'applicants', Assessments: 'assessments', Admissions: 'offers', Payments: 'payments', Enrollment: 'enrolledStudents', WaitingList: 'waitingList', Classes: 'classes', Intakes: 'intakes', Users: 'users', AuditLog: 'auditLog' };
const formatDate = (value) => value ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
const money = (value) => `UGX ${Number(value || 0).toLocaleString('en-UG')}`;
const rowName = (row) => [row.first_name, row.last_name].filter(Boolean).join(' ') || row.applicant || row.full_name || '—';
const today = new Date().toISOString().slice(0, 10);

function Login({ onLogin }) {
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      const result = await apiPost('login.php', { action: 'login', identifier: identifier.trim(), password });
      onLogin(result.data);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="login-page">
      <section className="login-aside">
        <div className="brand-lockup"><span className="brand-mark"><GraduationCap size={23} /></span><span>MAT <b>AEMS</b></span></div>
        <div className="login-message"><p className="eyebrow">ADMISSIONS OFFICE</p><h1>Every student journey starts here.</h1><p>A clear view of applications, decisions, and the people behind every record.</p></div>
        <div className="aside-foot"><span>MATENGA ACADEMY</span><span>EST. 1998</span></div>
      </section>
      <section className="login-main">
        <form className="login-form" onSubmit={submit}>
          <div className="mobile-brand brand-lockup"><span className="brand-mark"><GraduationCap size={23} /></span><span>MAT <b>AEMS</b></span></div>
          <p className="eyebrow">STAFF ACCESS</p><h2>Welcome back</h2><p className="muted">Sign in with your school account to continue.</p>
          <label>Email or username<input autoComplete="username" value={identifier} onChange={(event) => setIdentifier(event.target.value)} required placeholder="e.g. registrar" /></label>
          <label>Password<input autoComplete="current-password" type="password" value={password} onChange={(event) => setPassword(event.target.value)} required placeholder="Enter your password" /></label>
          {error && <div className="inline-error" role="alert">{error}</div>}
          <button className="button button-primary login-submit" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}<ArrowRight size={17} /></button>
          <p className="login-note"><ShieldCheck size={15} /> Secure access to the admissions database</p>
          <p className="api-note">API: {API_BASE_URL}</p>
        </form>
      </section>
    </main>
  );
}

function App() {
  const [user, setUser] = useState(() => {
    try { return JSON.parse(localStorage.getItem('mat-aems-user') || 'null'); } catch { return null; }
  });
  const [apiOnline, setApiOnline] = useState(null);
  const [page, setPage] = useState('Dashboard');
  const [mobileNav, setMobileNav] = useState(false);
  const [dashboard, setDashboard] = useState(null);
  const [currentTerm, setCurrentTerm] = useState(null);
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [query, setQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [modal, setModal] = useState(null);
  const [options, setOptions] = useState({});

  useEffect(() => {
    if (!user) return;
    apiGet('terms.php', { current: 1 }).then((result) => setCurrentTerm(result.data)).catch(() => setCurrentTerm(null));
  }, [user]);

  async function loadDashboard() {
    setLoading(true);
    setError('');
    try {
      const result = await apiGet('dashboard.php');
      setDashboard(result.data);
      setApiOnline(true);
    } catch (requestError) { setApiOnline(false); setError(requestError.message); }
    finally { setLoading(false); }
  }

  async function loadPage(nextPage = page) {
    if (nextPage === 'Dashboard') return loadDashboard();
    setLoading(true);
    setError('');
    try {
      const config = PAGE_CONFIG[nextPage];
      const params = { search: query || undefined, status: statusFilter || undefined, user_id: user.user_id };
      if (nextPage === 'AuditLog') params.limit = 100;
      const result = await apiGet(config.endpoint, params);
      setRows(Array.isArray(result.data) ? result.data : []);
      setApiOnline(true);
    } catch (requestError) { setApiOnline(false); setError(requestError.message); }
    finally { setLoading(false); }
  }

  useEffect(() => {
    if (user && page === 'Dashboard') loadDashboard();
  }, [user, page]);

  useEffect(() => {
    if (!user || page === 'Dashboard') return undefined;
    const timer = window.setTimeout(() => loadPage(page), 220);
    return () => window.clearTimeout(timer);
  }, [user, page, query, statusFilter]);

  function signIn(nextUser) {
    localStorage.setItem('mat-aems-user', JSON.stringify(nextUser));
    setUser(nextUser);
    setApiOnline(true);
    setPage(nextUser.role === 'Student' ? 'StudentPortal' : 'Dashboard');
  }

  function signOut() {
    localStorage.removeItem('mat-aems-user');
    setUser(null);
    setDashboard(null);
    setRows([]);
  }

  function navigate(nextPage) {
    setPage(nextPage);
    setQuery('');
    setStatusFilter('');
    setError('');
    setMobileNav(false);
  }

  async function openCreate() {
    const fields = CREATE_FIELDS[page] || [];
    const lookups = [...new Set(fields.map((field) => typeof field[4] === 'string' ? field[4] : null).filter(Boolean))];
    const resolved = {};
    await Promise.all(lookups.map(async (lookup) => {
      try {
        const endpoint = lookup === 'applicants' ? 'applicants.php' : `${lookup}.php`;
        const response = await apiGet(endpoint);
        resolved[lookup] = response.data || [];
      } catch { resolved[lookup] = []; }
    }));
    setOptions(resolved);
    setModal({ type: 'create', page });
  }

  async function saveRecord(formData) {
    const config = PAGE_CONFIG[page];
    const body = { ...formData, user_id: user.user_id };
    try {
      if (modal.type === 'edit') {
        await apiPut(config.endpoint, modal.row.applicant_id || modal.row.assessment_id || modal.row.offer_id || modal.row.payment_id || modal.row.class_id || modal.row.intake_id || modal.row.user_id, body);
      } else {
        await apiPost(config.endpoint, body);
      }
      setModal(null);
      setNotice(modal.type === 'edit' ? 'Record updated.' : 'Record created successfully.');
      window.setTimeout(() => setNotice(''), 3500);
      await loadPage(page);
    } catch (requestError) { setError(requestError.message); }
  }

  async function changeOffer(offer, response) {
    try {
      await apiPut('offers.php', offer.offer_id, { response, user_id: user.user_id });
      setNotice(`Offer marked ${response.toLowerCase()}.`);
      await loadPage('Admissions');
    } catch (requestError) { setError(requestError.message); }
  }

  async function deleteRecord(row) {
    const id = row.applicant_id || row.assessment_id || row.offer_id || row.payment_id || row.waiting_id || row.class_id || row.intake_id || row.user_id;
    if (!id || !window.confirm('Delete this record? This cannot be undone.')) return;
    try {
      await apiDelete(PAGE_CONFIG[page].endpoint, id, user.user_id);
      setNotice('Record deleted.');
      await loadPage(page);
    } catch (requestError) { setError(requestError.message); }
  }

  if (!user) return <Login onLogin={signIn} />;
  if (page === 'StudentPortal') return <StudentPortal user={user} onLogout={signOut} />;

  const visibleNav = NAV_ITEMS.filter((item) => user.role === 'Administrator' || item.id !== 'Users' && item.id !== 'AuditLog' || user.role === 'Administrator');
  const config = PAGE_CONFIG[page];

  return (
    <div className="app-shell">
      <aside className={`sidebar ${mobileNav ? 'sidebar-open' : ''}`}>
        <div className="sidebar-brand"><span className="brand-mark"><GraduationCap size={22} /></span><span className="brand-name">MAT <b>AEMS</b></span><button className="icon-button mobile-close" aria-label="Close menu" onClick={() => setMobileNav(false)}><X size={19} /></button></div>
        <div className="school-switch"><span className="school-monogram">M</span><span><b>Matenga Academy</b><small>Admissions office</small></span><ChevronDown size={15} /></div>
        <nav className="side-nav" aria-label="Main navigation">
          {['Workspace', 'Admissions', 'Setup', 'Administration'].map((group) => {
            const items = visibleNav.filter((item) => item.group === group);
            if (!items.length) return null;
            return <div className="nav-group" key={group}><p className="nav-heading">{group}</p>{items.map((item) => {
              const Icon = item.icon;
              return <button key={item.id} className={`nav-item ${page === item.id ? 'nav-active' : ''}`} onClick={() => navigate(item.id)}><Icon size={18} strokeWidth={1.8} /><span>{item.label}</span>{item.id === 'Applicants' && dashboard?.statistics?.submitted_applications > 0 && <span className="nav-count">{dashboard.statistics.submitted_applications}</span>}</button>;
            })}</div>;
          })}
        </nav>
        <div className="sidebar-bottom"><div className="term-mini"><span className="term-dot" /><span><b>{currentTerm?.term_name || 'Academic session'}</b><small>{currentTerm?.academic_year || 'Matenga Academy'}</small></span></div><div className="user-mini"><span className="avatar">{user.full_name?.slice(0, 1) || 'U'}</span><span className="user-mini-copy"><b>{user.full_name}</b><small>{user.role}</small></span><button className="icon-button logout-button" title="Sign out" onClick={signOut}><LogOut size={17} /></button></div></div>
      </aside>

      <main className="main-area">
        <header className="topbar"><button className="icon-button mobile-menu" aria-label="Open menu" onClick={() => setMobileNav(true)}><Menu size={21} /></button><div className="breadcrumbs"><span>MAT AEMS</span><span className="crumb-slash">/</span><b>{page === 'Dashboard' ? 'Overview' : config?.title || page}</b></div><div className="topbar-right"><span className={`live-indicator ${apiOnline === false ? 'live-offline' : ''}`}><i />{apiOnline === null ? 'Checking API' : apiOnline ? 'API connected' : 'API unavailable'}</span><span className="topbar-divider" /><button className="icon-button notification-button" title="Notifications"><Bell size={18} /><i /></button><span className="topbar-date">{new Date().toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })}</span></div></header>
        <div className="page-content">
          {error && <div className="error-banner" role="alert"><span>{error}</span><button className="icon-button" onClick={() => setError('')} aria-label="Dismiss"><X size={17} /></button></div>}
          {notice && <div className="success-banner" role="status"><Check size={17} /><span>{notice}</span><button className="icon-button" onClick={() => setNotice('')} aria-label="Dismiss"><X size={17} /></button></div>}
          {page === 'Dashboard' ? <Dashboard data={dashboard} loading={loading} onNavigate={navigate} onRefresh={loadDashboard} /> : config ? <DataPage
            page={page} config={config} rows={rows} loading={loading} query={query} setQuery={setQuery} statusFilter={statusFilter} setStatusFilter={setStatusFilter}
            onCreate={openCreate} onRefresh={() => loadPage(page)} onDelete={deleteRecord} onEdit={(row) => setModal({ type: 'edit', page, row })} onOffer={changeOffer} onSelect={(row) => setModal({ type: 'details', page, row })}
          /> : <div className="page-heading"><h1>{page}</h1></div>}
        </div>
      </main>
      {mobileNav && <button className="nav-backdrop" aria-label="Close navigation" onClick={() => setMobileNav(false)} />}
      {modal && <RecordModal modal={modal} pageConfig={PAGE_CONFIG[modal.page]} options={options} user={user} onClose={() => setModal(null)} onSave={saveRecord} onNotice={setNotice} />}
    </div>
  );
}

function Dashboard({ data, loading, onNavigate, onRefresh }) {
  const stats = data?.statistics || {};
  const statCards = [
    { label: 'Applications received', value: stats.total_applicants, note: `${stats.submitted_applications || 0} awaiting review`, icon: FileText, tone: 'sage', page: 'Applicants' },
    { label: 'Shortlisted', value: stats.shortlisted_applicants, note: `${stats.assessed_applicants || 0} assessed`, icon: ClipboardCheck, tone: 'blue', page: 'Assessments' },
    { label: 'Offers issued', value: stats.offered_places, note: `${stats.accepted_applicants || 0} accepted`, icon: BadgeCheck, tone: 'orange', page: 'Admissions' },
    { label: 'Places available', value: stats.available_vacancies, note: `${stats.filled_vacancies || 0} places filled`, icon: GraduationCap, tone: 'plum', page: 'Classes' },
  ];

  return <>
    <section className="welcome-row"><div><p className="eyebrow">ADMISSIONS OVERVIEW</p><h1>Good morning<span className="period-dot">.</span></h1><p className="muted">A live view of the school’s application pipeline.</p></div><button className="button button-quiet" onClick={onRefresh}><Activity size={16} /> Refresh data</button></section>
    <section className="session-banner"><div className="session-icon"><CalendarDays size={20} /></div><div><span className="session-label">CURRENT INTAKE</span><b>{data?.active_intake?.intake_name || 'No open intake'}</b><small>{data?.active_intake ? `${formatDate(data.active_intake.opening_date)} – ${formatDate(data.active_intake.closing_date)}` : 'Set an intake to open applications'}</small></div><span className={`status-pill ${data?.active_intake?.status === 'Open' ? 'status-open' : 'status-neutral'}`}>{data?.active_intake?.status || 'Not set'}</span></section>
    <section className="stat-grid">{statCards.map(({ label, value, note, icon: Icon, tone, page }) => <button className="stat-card" key={label} onClick={() => onNavigate(page)}><span className={`stat-icon icon-${tone}`}><Icon size={20} /></span><span className="stat-label">{label}</span><strong>{loading ? '—' : Number(value || 0).toLocaleString()}</strong><span className="stat-note">{note}<ArrowRight size={13} /></span></button>)}</section>
    <section className="dashboard-grid">
      <div className="panel recent-panel"><div className="panel-heading"><div><p className="eyebrow">LATEST RECORDS</p><h2>Recent applicants</h2></div><button className="text-button" onClick={() => onNavigate('Applicants')}>View all <ArrowRight size={15} /></button></div>
        <div className="table-wrap"><table><thead><tr><th>Applicant</th><th>Application</th><th>Class</th><th>Received</th><th>Status</th></tr></thead><tbody>{(data?.recent_applicants || []).slice(0, 6).map((row) => <tr key={row.applicant_id}><td><div className="person-cell"><span className="person-avatar">{row.first_name?.slice(0, 1)}</span><b>{rowName(row)}</b></div></td><td className="mono-cell">{row.application_no}</td><td>{row.class_name || '—'}</td><td>{formatDate(row.application_date)}</td><td><Status value={row.status} /></td></tr>)}{!loading && !data?.recent_applicants?.length && <EmptyRow colSpan={5} text="No applicant records yet." />}</tbody></table></div>
      </div>
      <div className="panel pipeline-panel"><div className="panel-heading"><div><p className="eyebrow">ADMISSIONS PIPELINE</p><h2>Application status</h2></div><SlidersHorizontal size={17} className="muted-icon" /></div><div className="pipeline-list">{[
        ['Submitted', stats.submitted_applications, 'pipeline-sage'], ['Shortlisted', stats.shortlisted_applicants, 'pipeline-blue'], ['Assessed', stats.assessed_applicants, 'pipeline-gold'], ['Offered a place', stats.offered_places, 'pipeline-coral'], ['Enrolled', stats.enrolled_students, 'pipeline-green'],
      ].map(([label, amount, tone]) => { const max = Math.max(Number(stats.total_applicants || 1), 1); return <div className="pipeline-item" key={label}><div><span>{label}</span><b>{Number(amount || 0)}</b></div><div className="pipeline-track"><i className={tone} style={{ width: `${Math.min(Number(amount || 0) / max * 100, 100)}%` }} /></div></div>; })}</div><button className="panel-link" onClick={() => onNavigate('Admissions')}>Open admissions <ArrowRight size={15} /></button></div>
    </section>
    <section className="lower-grid"><div className="panel capacity-panel"><div className="panel-heading"><div><p className="eyebrow">SEAT PLANNING</p><h2>Class capacity</h2></div><button className="text-button" onClick={() => onNavigate('Classes')}>All classes <ArrowRight size={15} /></button></div><div className="capacity-list">{(data?.class_capacities || []).slice(0, 5).map((item) => { const capacity = Number(item.capacity || 0); const enrolled = Number(item.enrolled_count || item.students_enrolled || 0); const percent = capacity ? Math.min(enrolled / capacity * 100, 100) : 0; return <div className="capacity-row" key={item.class_id}><div className="capacity-name"><b>{item.class_name}</b><span>{item.school_level || item.stream || 'Class'}</span></div><div className="capacity-bar"><i style={{ width: `${percent}%` }} /></div><small>{enrolled}/{capacity || '—'}</small></div>; })}{!data?.class_capacities?.length && <p className="empty-copy">Class capacity data will appear here.</p>}</div></div>
      <div className="panel quick-panel"><div className="panel-heading"><div><p className="eyebrow">SHORTCUTS</p><h2>Quick actions</h2></div><FilePlus2 size={18} className="muted-icon" /></div><div className="quick-actions"><button onClick={() => onNavigate('Applicants')}><span className="quick-icon quick-green"><Users size={18} /></span><span><b>Review applicants</b><small>Search the application register</small></span><ArrowRight size={16} /></button><button onClick={() => onNavigate('Assessments')}><span className="quick-icon quick-gold"><ClipboardCheck size={18} /></span><span><b>Record an assessment</b><small>Enter screening results</small></span><ArrowRight size={16} /></button><button onClick={() => onNavigate('Payments')}><span className="quick-icon quick-coral"><CircleDollarSign size={18} /></span><span><b>Log a payment</b><small>Issue a fee receipt</small></span><ArrowRight size={16} /></button></div></div></section>
  </>;
}

function DataPage({ page, config, rows, loading, query, setQuery, statusFilter, setStatusFilter, onCreate, onRefresh, onDelete, onEdit, onOffer, onSelect }) {
  const supportsCreate = Boolean(config.add);
  const statuses = page === 'Applicants' ? ['Submitted', 'Shortlisted', 'Assessed', 'Offered', 'Accepted', 'Rejected', 'Enrolled', 'Waitlisted'] : [];
  return <>
    <section className="page-heading"><div><p className="eyebrow">{config.title.toUpperCase()}</p><h1>{config.title}</h1><p className="muted">{config.subtitle}</p></div><div className="heading-actions"><button className="button button-quiet" onClick={onRefresh}><Activity size={16} /><span>Refresh</span></button>{supportsCreate && <button className="button button-primary" onClick={onCreate}><Plus size={17} />{config.add}</button>}</div></section>
    <section className="panel data-panel"><div className="table-toolbar"><div className="search-box"><Search size={17} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={config.search} aria-label={config.search} /></div><div className="toolbar-filters">{statuses.length > 0 && <label className="filter-select"><SlidersHorizontal size={15} /><select value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}><option value="">All statuses</option>{statuses.map((status) => <option key={status}>{status}</option>)}</select><ChevronDown size={14} /></label>}<span className="record-count">{rows.length} records</span></div></div>
      <div className="table-wrap"><table className="records-table"><thead><tr>{config.columns.map(([, label]) => <th key={label}>{label}</th>)}<th className="actions-heading">Actions</th></tr></thead><tbody>{loading ? <EmptyRow colSpan={config.columns.length + 1} text="Loading records…" /> : rows.map((row, index) => <tr key={row.applicant_id || row.assessment_id || row.offer_id || row.payment_id || row.enrolment_id || row.waiting_id || row.class_id || row.intake_id || row.user_id || row.log_id || index} onClick={() => onSelect(row)} className="clickable-row">{config.columns.map(([key]) => <td key={key}>{renderCell(page, key, row)}</td>)}<td className="row-actions" onClick={(event) => event.stopPropagation()}>{page === 'Admissions' && row.response === 'Pending' ? <><button className="mini-action accept-action" onClick={() => onOffer(row, 'Accepted')} title="Accept offer"><Check size={15} /></button><button className="mini-action decline-action" onClick={() => onOffer(row, 'Declined')} title="Decline offer"><X size={15} /></button></> : page === 'Applicants' || page === 'Classes' || page === 'Intakes' || page === 'Users' ? <><button className="mini-action" onClick={() => onEdit(row)} title="Edit record"><Settings2 size={15} /></button><button className="mini-action danger-action" onClick={() => onDelete(row)} title="Delete record"><X size={15} /></button></> : page === 'WaitingList' ? <button className="mini-action danger-action" onClick={() => onDelete(row)} title="Remove from waiting list"><X size={15} /></button> : <button className="mini-action" onClick={() => onSelect(row)} title="View details"><ArrowRight size={15} /></button>}</td></tr>)}{!loading && !rows.length && <EmptyRow colSpan={config.columns.length + 1} text="No records match this view." />}</tbody></table></div>
      <footer className="table-footer"><span>Showing {rows.length ? 1 : 0}–{rows.length} of {rows.length} records</span><button className="button button-quiet export-button" onClick={() => exportRows(config, rows)}><ArrowDownToLine size={15} /> Export CSV</button></footer>
    </section>
  </>;
}

function renderCell(page, key, row) {
  if (key === 'name' || key === 'applicant') return <div className="person-cell"><span className="person-avatar">{rowName(row).slice(0, 1)}</span><b>{rowName(row)}</b></div>;
  if (key === 'status' || key === 'response') return <Status value={row[key]} />;
  if (key === 'is_active') return <Status value={Number(row.is_active) ? 'Active' : 'Inactive'} />;
  if (['application_date', 'assessment_date', 'offer_date', 'response_deadline', 'payment_date', 'enrolment_date', 'date_added', 'opening_date', 'closing_date', 'action_time', 'last_login'].includes(key)) return formatDate(row[key]);
  if (key === 'amount') return money(row.amount);
  if (key === 'score') return row.score == null ? '—' : `${row.score}${row.max_score ? ` / ${row.max_score}` : ''}`;
  if (key === 'application_no' || key === 'admission_no' || key === 'receipt_no') return <span className="mono-cell">{row[key] || '—'}</span>;
  if (key === 'position') return <span className="position-number">{row.position || '—'}</span>;
  if (key === 'details') return <span className="details-cell">{row.details || '—'}</span>;
  return row[key] ?? '—';
}

function Status({ value }) {
  const normalized = String(value || 'Unknown').toLowerCase().replaceAll(' ', '-');
  return <span className={`status-pill status-${normalized}`}>{value || 'Unknown'}</span>;
}

function EmptyRow({ colSpan, text }) { return <tr><td className="empty-cell" colSpan={colSpan}>{text}</td></tr>; }

function exportRows(config, rows) {
  const escape = (value) => `"${String(value ?? '').replaceAll('"', '""')}"`;
  const csv = [config.columns.map(([, label]) => label), ...rows.map((row) => config.columns.map(([key]) => key === 'applicant' || key === 'name' ? rowName(row) : row[key]))].map((line) => line.map(escape).join(',')).join('\n');
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
  const link = document.createElement('a'); link.href = url; link.download = `${config.title.toLowerCase().replaceAll(' ', '-')}.csv`; link.click(); URL.revokeObjectURL(url);
}

function RecordModal({ modal, pageConfig, options, user, onClose, onSave, onNotice }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const isDetails = modal.type === 'details';
  const fields = CREATE_FIELDS[modal.page] || [];
  const initial = modal.row || {};

  async function submit(event) {
    event.preventDefault();
    setBusy(true); setError('');
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    if (modal.page === 'Applicants' && modal.type === 'edit') delete data.intake_id;
    try { await onSave(data); } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  async function addToWaitingList() {
    try {
      const intakeId = initial.intake_id;
      await apiPost('waiting_list.php', { applicant_id: initial.applicant_id, intake_id: intakeId, user_id: user.user_id });
      onNotice('Applicant added to the waiting list.'); onClose();
    } catch (requestError) { setError(requestError.message); }
  }

  return <div className="modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose(); }}><section className="record-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title"><header className="modal-header"><div><p className="eyebrow">{isDetails ? 'RECORD DETAILS' : modal.type === 'edit' ? 'UPDATE RECORD' : 'NEW RECORD'}</p><h2 id="modal-title">{isDetails ? pageConfig.title.replace(/s$/, '') : modal.type === 'edit' ? `Edit ${pageConfig.title.replace(/s$/, '').toLowerCase()}` : pageConfig.add}</h2></div><button className="icon-button" onClick={onClose} aria-label="Close"><X size={19} /></button></header>
    {isDetails ? <div className="detail-content">{Object.entries(initial).filter(([key, value]) => value !== null && value !== '' && !key.endsWith('_id')).map(([key, value]) => <div className="detail-row" key={key}><span>{key.replaceAll('_', ' ')}</span><b>{key.includes('date') || key.endsWith('_at') ? formatDate(value) : String(value)}</b></div>)}{modal.page === 'Applicants' && initial.status !== 'Enrolled' && <button className="button button-primary full-button" onClick={addToWaitingList}><Plus size={16} /> Add to waiting list</button>}</div> : <form onSubmit={submit}><div className="form-grid">{fields.map(([name, label, type, required, choices]) => {
      const value = modal.type === 'edit' ? initial[name] ?? '' : (type === 'date' && ['application_date', 'assessment_date', 'offer_date', 'payment_date'].includes(name) ? today : '');
      const optionsList = typeof choices === 'string' ? options[choices] || [] : null;
      const optionalPasswordEdit = modal.type === 'edit' && name === 'password';
      return <label className={type === 'text' && name === 'comments' ? 'field-wide' : ''} key={name}>{optionalPasswordEdit ? 'New password (optional)' : label}{type === 'select' ? <select name={name} defaultValue={value} required={required}><option value="">Select…</option>{optionsList ? optionsList.map((item) => <option key={item.applicant_id || item.class_id || item.intake_id || item.term_id} value={item.applicant_id || item.class_id || item.intake_id || item.term_id}>{item.first_name ? `${rowName(item)} · ${item.application_no}` : item.class_name || item.intake_name || `${item.term_name} ${item.academic_year}`}</option>) : choices.map((item) => <option key={item}>{item}</option>)}</select> : <input name={name} type={type} defaultValue={value} required={required && !optionalPasswordEdit} min={type === 'number' ? '0' : undefined} />}</label>;
    })}</div>{error && <div className="inline-error" role="alert">{error}</div>}<div className="modal-actions"><button type="button" className="button button-quiet" onClick={onClose}>Cancel</button><button className="button button-primary" disabled={busy}>{busy ? 'Saving…' : 'Save record'}<ArrowRight size={16} /></button></div></form>}
  </section></div>;
}

function StudentPortal({ user, onLogout }) {
  const [details, setDetails] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { if (user.linked_id) apiGet('applicants.php', { id: user.linked_id }).then((result) => setDetails(result.data)).catch((reason) => setError(reason.message)); }, [user]);
  return <main className="student-page"><header className="student-header"><div className="brand-lockup"><span className="brand-mark"><GraduationCap size={22} /></span><span>MAT <b>AEMS</b></span></div><button className="button button-quiet" onClick={onLogout}><LogOut size={16} /> Sign out</button></header><section className="student-content"><p className="eyebrow">STUDENT ADMISSION PORTAL</p><h1>Welcome, {user.full_name?.split(' ')[0]}.</h1><p className="muted">Your application details and admission progress.</p>{error && <div className="error-banner">{error}</div>}{details ? <div className="panel student-record"><div className="student-status"><span className="eyebrow">APPLICATION STATUS</span><Status value={details.status} /></div><h2>{rowName(details)}</h2><p className="mono-cell">{details.application_no}</p><div className="student-detail-grid"><div><small>Class applied for</small><b>{details.class_name}</b></div><div><small>Intake</small><b>{details.intake_name}</b></div><div><small>Application date</small><b>{formatDate(details.application_date)}</b></div><div><small>Date of birth</small><b>{formatDate(details.date_of_birth)}</b></div></div>{details.offers?.length > 0 && <div className="student-offer"><b>Admission offer</b><span>{details.offers[0].class_offered_name} · respond by {formatDate(details.offers[0].response_deadline)}</span><Status value={details.offers[0].response} /></div>}</div> : !error && <div className="panel student-record">{user.linked_id ? 'Loading your application…' : 'Your account is not linked to an applicant record yet. Please contact the admissions office.'}</div>}</section></main>;
}

export default App;