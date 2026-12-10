import { useEffect, useState, useCallback } from 'react'
import { api } from './api'
import './App.css'

const money = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2 })
const badge = (s) => <span className={'badge ' + s}>{String(s).replace('_', ' ')}</span>

function useList(path) {
  const [rows, setRows] = useState([])
  const [err, setErr] = useState('')
  const load = useCallback(() => api.get(path).then((r) => { setRows(r); setErr('') }).catch((e) => setErr(e.message)), [path])
  useEffect(() => { load() }, [load])
  return [rows, load, err]
}

function useAct(done) {
  const [msg, setMsg] = useState(null)
  const run = async (fn, ok) => {
    try {
      const r = await fn()
      setMsg({ ok: true, text: typeof ok === 'function' ? ok(r) : ok })
      if (done) done()
    } catch (e) { setMsg({ ok: false, text: e.message }) }
  }
  return [msg, run]
}

const Msg = ({ m, err }) => (m || err) ? <p className={m && m.ok ? 'ok' : 'err'}>{m ? m.text : err}</p> : null

function Table({ rows, cols, actions }) {
  if (!rows.length) return <p className="muted">No records.</p>
  return (
    <div className="scroll"><table>
      <thead><tr>{cols.map((c) => <th key={c[0]}>{c[1]}</th>)}{actions && <th></th>}</tr></thead>
      <tbody>{rows.map((r, i) => (
        <tr key={r.id ?? r.bill_id ?? i}>
          {cols.map((c) => <td key={c[0]}>{c[2] ? c[2](r[c[0]]) : r[c[0]]}</td>)}
          {actions && <td>{actions(r)}</td>}
        </tr>))}</tbody>
    </table></div>
  )
}

const Logo = () => (
  <svg className="logo" width="30" height="30" viewBox="0 0 34 34" aria-hidden="true">
    <rect x="4" y="20" width="6" height="10" rx="2" /><rect x="14" y="13" width="6" height="17" rx="2" /><rect x="24" y="4" width="6" height="26" rx="2" />
  </svg>
)

function Login({ onLogin }) {
  const [u, setU] = useState('')
  const [p, setP] = useState('')
  const [err, setErr] = useState('')
  const submit = async (e) => {
    e.preventDefault(); setErr('')
    try { onLogin(await api.post('login.php', { username: u, password: p })) } catch (x) { setErr(x.message) }
  }
  const demo = (a, b) => { setU(a); setP(b); setErr('') }
  return (
    <div className="login-wrap">
      <section className="hero">
        <div className="brand"><Logo /><span>WiFiLumina</span></div>
        <h1>Internet billing for Sta. Lumina</h1>
        <p>Keep subscriber accounts, monthly bills and payments in one place, so nobody is overcharged and no unpaid account stays connected.</p>
        <ul>
          <li>Plan changes mid-month are billed fairly, day by day</li>
          <li>Accounts unpaid for over 30 days show up on a disconnect list</li>
          <li>Subscribers see only their own bills and payments</li>
        </ul>
      </section>
      <section className="signin">
        <h2>Log in</h2>
        <form onSubmit={submit}>
          <label>Username<input value={u} onChange={(e) => setU(e.target.value)} autoComplete="username" /></label>
          <label>Password<input type="password" value={p} onChange={(e) => setP(e.target.value)} autoComplete="current-password" /></label>
          <button className="primary">Log in</button>
        </form>
        <Msg err={err} />
        <div className="demo">
          <p>Demo accounts: staff1 / staff123 (Billing Staff), maria / maria123 (Subscriber). Click one to fill the form.</p>
          <button type="button" onClick={() => demo('staff1', 'staff123')}>Billing Staff</button>
          <button type="button" onClick={() => demo('maria', 'maria123')}>Subscriber</button>
        </div>
      </section>
    </div>
  )
}

function Subscribers({ staff }) {
  const [rows, load, err] = useList('subscribers.php')
  const [plans] = useList('plans.php')
  const [msg, run] = useAct(load)
  if (!staff) {
    const s = rows[0]
    return s ? (
      <div className="card">
        <p><b>{s.full_name}</b> · {s.email} · {s.phone}</p><p>{s.address}</p>
        <p>Plan: <b>{s.plan_name}</b> ({money(s.monthly_fee)}/month) · Status: {badge(s.account_status)}</p>
      </div>) : <Msg err={err || 'No subscriber account linked to this login.'} />
  }
  const change = (s, plan_id) => run(() => api.put(`subscribers.php?id=${s.id}`, { plan_id: Number(plan_id) }),
    (r) => `Plan changed. Prorated charge: ${money(r.prorated_charge)}`)
  const toggle = (s) => run(() => api.put(`subscribers.php?id=${s.id}`,
    { account_status: s.account_status === 'active' ? 'disconnected' : 'active' }), 'Account status updated.')
  return (
    <div className="card"><Msg m={msg} err={err} />
      <Table rows={rows} cols={[['full_name', 'Name'], ['phone', 'Phone'], ['monthly_fee', 'Fee', money], ['account_status', 'Status', badge]]}
        actions={(s) => (<>
          <select value={s.plan_id} onChange={(e) => change(s, e.target.value)}>
            {plans.map((p) => <option key={p.id} value={p.id} disabled={p.status !== 'active'}>{p.plan_name}</option>)}
          </select>
          <button className="sm" onClick={() => toggle(s)}>{s.account_status === 'active' ? 'Disconnect' : 'Reconnect'}</button>
        </>)} />
    </div>
  )
}

function Plans() {
  const [rows, load, err] = useList('plans.php')
  const [msg, run] = useAct(load)
  const [f, setF] = useState({ plan_name: '', speed: '', monthly_fee: '' })
  const add = (e) => { e.preventDefault(); run(() => api.post('plans.php', { ...f, monthly_fee: Number(f.monthly_fee) }), 'Plan added.') }
  const toggle = (p) => run(() => api.put(`plans.php?id=${p.id}`, { status: p.status === 'active' ? 'inactive' : 'active' }), 'Plan updated.')
  return (
    <div className="card">
      <form className="row" onSubmit={add}>
        <input placeholder="Name" value={f.plan_name} onChange={(e) => setF({ ...f, plan_name: e.target.value })} />
        <input placeholder="Speed (25 Mbps)" value={f.speed} onChange={(e) => setF({ ...f, speed: e.target.value })} />
        <input placeholder="Monthly fee" type="number" value={f.monthly_fee} onChange={(e) => setF({ ...f, monthly_fee: e.target.value })} />
        <button>Add plan</button>
      </form>
      <Msg m={msg} err={err} />
      <Table rows={rows} cols={[['plan_name', 'Plan'], ['speed', 'Speed'], ['monthly_fee', 'Fee', money], ['status', 'Status', badge]]}
        actions={(p) => <button className="sm" onClick={() => toggle(p)}>{p.status === 'active' ? 'Deactivate' : 'Activate'}</button>} />
    </div>
  )
}

function Bills({ staff }) {
  const [rows, load, err] = useList('bills.php')
  const [subs] = useList(staff ? 'subscribers.php' : 'plans.php')
  const [msg, run] = useAct(load)
  const [sid, setSid] = useState('')
  const [month, setMonth] = useState(new Date().toISOString().slice(0, 7))
  const gen = (e) => { e.preventDefault(); run(() => api.post('bills.php', { subscriber_id: Number(sid), billing_period: month }), 'Bill generated.') }
  return (
    <div className="card">
      {staff && (
        <form className="row" onSubmit={gen}>
          <select value={sid} onChange={(e) => setSid(e.target.value)}>
            <option value="">Choose subscriber</option>{subs.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
          </select>
          <input type="month" value={month} onChange={(e) => setMonth(e.target.value)} />
          <button>Generate bill</button>
        </form>)}
      <Msg m={msg} err={err} />
      <Table rows={rows} cols={[['billing_period', 'Period', (d) => String(d).slice(0, 7)], ['plan_name', 'Plan'],
        ['prorated_charge', 'Prorated', money], ['total_amount', 'Total', money], ['due_date', 'Due'], ['payment_status', 'Status', badge]]} />
    </div>
  )
}

function Payments({ staff }) {
  const [rows, load, err] = useList('payments.php')
  const [bills, loadBills] = useList('bills.php')
  const [msg, run] = useAct(() => { load(); loadBills() })
  const [f, setF] = useState({ bill_id: '', amount_paid: '', payment_method: 'cash', reference_number: '' })
  const unpaid = bills.filter((b) => b.payment_status !== 'paid')
  const pay = (e) => {
    e.preventDefault()
    run(() => api.post('payments.php', { ...f, bill_id: Number(f.bill_id), amount_paid: Number(f.amount_paid) }),
      (r) => `Payment recorded. Bill is ${r.bill_status.replace('_', ' ')}; balance left ${money(r.balance_left)}.`)
  }
  return (
    <div className="card">
      {staff && (
        <form className="row" onSubmit={pay}>
          <select value={f.bill_id} onChange={(e) => setF({ ...f, bill_id: e.target.value })}>
            <option value="">Choose unpaid bill</option>
            {unpaid.map((b) => <option key={b.id} value={b.id}>{b.full_name} · {String(b.billing_period).slice(0, 7)} · {money(b.total_amount)}</option>)}
          </select>
          <input placeholder="Amount" type="number" step="0.01" value={f.amount_paid} onChange={(e) => setF({ ...f, amount_paid: e.target.value })} />
          <select value={f.payment_method} onChange={(e) => setF({ ...f, payment_method: e.target.value })}>
            <option value="cash">Cash</option><option value="gcash">GCash</option><option value="bank_transfer">Bank transfer</option>
          </select>
          <input placeholder="Reference no." value={f.reference_number} onChange={(e) => setF({ ...f, reference_number: e.target.value })} />
          <button>Record payment</button>
        </form>)}
      <Msg m={msg} err={err} />
      <Table rows={rows} cols={[['payment_date', 'Date'], ...(staff ? [['full_name', 'Subscriber']] : []),
        ['amount_paid', 'Amount', money], ['payment_method', 'Method'], ['reference_number', 'Reference']]} />
    </div>
  )
}

function Overdue() {
  const [rows, load, err] = useList('overdue.php')
  const [msg, run] = useAct(load)
  const off = (r) => run(() => api.put(`subscribers.php?id=${r.subscriber_id}`, { account_status: 'disconnected' }), 'Account disconnected.')
  return (
    <div className="card"><Msg m={msg} err={err} />
      <Table rows={rows} cols={[['full_name', 'Subscriber'], ['total_amount', 'Amount', money], ['due_date', 'Due'],
        ['days_overdue', 'Days overdue'], ['account_status', 'Status', badge]]}
        actions={(r) => r.account_status === 'active' && <button className="sm" onClick={() => off(r)}>Disconnect</button>} />
    </div>
  )
}

export default function App() {
  const [user, setUser] = useState(undefined)
  const [tab, setTab] = useState('')
  useEffect(() => { api.get('login.php').then(setUser).catch(() => setUser(null)) }, [])
  if (user === undefined) return <p className="muted center">Loading…</p>
  if (!user) return <Login onLogin={(u) => { setUser(u); setTab('') }} />

  const staff = user.role === 'billing_staff'
  const tabs = staff
    ? [['subscribers', 'Subscribers'], ['plans', 'Plans'], ['bills', 'Bills'], ['payments', 'Payments'], ['overdue', 'Overdue']]
    : [['subscribers', 'My account'], ['bills', 'My bills'], ['payments', 'Payments']]
  const cur = tab || tabs[0][0]
  const logout = async () => { await api.del('login.php').catch(() => {}); setUser(null) }
  const head = {
    subscribers: staff ? ['Subscribers', 'Change a subscriber’s plan (the bill is prorated), or disconnect and reconnect their service.'] : ['My account', 'Your details, current plan and connection status.'],
    plans: ['Plans', 'The internet plans you offer. Inactive plans cannot be chosen.'],
    bills: staff ? ['Bills', 'Generate one bill per subscriber for each month.'] : ['My bills', 'What you owe and when it is due.'],
    payments: staff ? ['Payments', 'Record what a subscriber paid against an unpaid bill.'] : ['Payment history', 'Every payment you have made.'],
    overdue: ['Overdue accounts', 'Unpaid for more than 30 days. These accounts can be disconnected.'],
  }[cur]
  return (
    <div className="shell">
      <aside>
        <div className="brand"><Logo /><span>WiFiLumina</span></div>
        <nav>{tabs.map((t) => <button key={t[0]} className={cur === t[0] ? 'on' : ''} onClick={() => setTab(t[0])}>{t[1]}</button>)}</nav>
        <div className="me"><b>{user.username}</b><span>{staff ? 'Billing Staff' : 'Subscriber'}</span><button className="ghost" onClick={logout}>Log out</button></div>
      </aside>
      <main>
        <div className="pagehead"><h1>{head[0]}</h1><p>{head[1]}</p></div>
        {cur === 'subscribers' && <Subscribers staff={staff} />}
        {cur === 'plans' && staff && <Plans />}
        {cur === 'bills' && <Bills staff={staff} />}
        {cur === 'payments' && <Payments staff={staff} />}
        {cur === 'overdue' && staff && <Overdue />}
      </main>
    </div>
  )
}
