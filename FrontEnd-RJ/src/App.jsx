import { useEffect, useState, useSyncExternalStore } from 'react'
import { Assistant } from './Assistant.jsx'
import { KnowledgeDocuments } from './KnowledgeDocuments.jsx'
import { api, clearSession, getSession, restoreSession, signIn, signOut, subscribeSession } from './api.js'
import { Directory, Users } from './Admin.jsx'
import { avatarInitials, canRequestSupport, dateTime, hasRole, roleNames, useResource } from './helpdesk.js'
import { TicketDetail } from './TicketDetail.jsx'
import { TicketForm } from './TicketForm.jsx'
import { Overview, TicketList } from './TicketLists.jsx'
import { Field, Heading, Notice, Resource } from './ui.jsx'

function subscribeHash(listener) {
  window.addEventListener('hashchange', listener)
  return () => window.removeEventListener('hashchange', listener)
}

function getHash() {
  return window.location.hash.slice(1) || '/'
}

const navigate = path => { window.location.hash = path }

function Login({ notice, onSignedIn }) {
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    setError(null)
    setBusy(true)
    try {
      await signIn(form.get('login').trim(), form.get('password'))
      onSignedIn()
    } catch (failure) {
      setError(failure)
    } finally {
      setBusy(false)
    }
  }
  return (
    <main className="login">
      <section className="login-brand">
        <div className="brand"><span className="mark">IT</span><span>Helpdesk<span className="brand-sub">MANAGEMENT</span></span></div>
        <div className="login-intro">
          <h1>Cổng hỗ trợ<br />công nghệ thông tin</h1>
          <p>Gửi yêu cầu hỗ trợ, theo dõi người phụ trách và xem tiến độ xử lý trong một nơi.</p>
          <ol aria-label="Quy trình hỗ trợ"><li>Tiếp nhận</li><li>Phân công</li><li>Xử lý</li><li>Hoàn tất</li></ol>
        </div>
      </section>
      <section className="login-content">
        <form className="panel login-form stack" onSubmit={submit}>
          <div><h2>Đăng nhập hệ thống</h2><p>Dùng tài khoản được cấp để truy cập IT Helpdesk.</p></div>
          <Notice>{notice}</Notice>
          <Notice tone="error">{error?.message}</Notice>
          <Field label="Email hoặc tên đăng nhập"><input name="login" autoComplete="username" required /></Field>
          <Field label="Mật khẩu"><input name="password" type="password" autoComplete="current-password" required /></Field>
          <button type="submit" className="button primary" disabled={busy}>{busy ? 'Đang đăng nhập…' : 'Đăng nhập'}</button>
        </form>
      </section>
    </main>
  )
}

function Profile() {
  const result = useResource('profile', async signal => (await api('/auth/me', { signal })).data)
  return (
    <>
      <Heading eyebrow="Tài khoản" title="Hồ sơ cá nhân" />
      <section className="panel">
        <Resource result={result}>{user => (
          <dl className="metadata">
            <div><dt>Họ và tên</dt><dd>{user.fullName}</dd></div>
            <div><dt>Tên đăng nhập</dt><dd>{user.username}</dd></div>
            <div><dt>Email</dt><dd>{user.email}</dd></div>
            <div><dt>Số điện thoại</dt><dd>{user.phone || '—'}</dd></div>
            <div><dt>Phòng ban</dt><dd>{user.department?.name || '—'}</dd></div>
            <div><dt>Vai trò</dt><dd>{user.roles.map(role => roleNames[role.name] || role.name).join(', ')}</dd></div>
            <div><dt>Đăng nhập gần nhất</dt><dd>{dateTime(user.lastLoginAt)}</dd></div>
          </dl>
        )}</Resource>
      </section>
    </>
  )
}

function Password({ onChanged }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  async function submit(event) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const currentPassword = form.get('currentPassword')
    const newPassword = form.get('newPassword')
    if (newPassword !== form.get('confirmation')) {
      setError('Hai lần nhập mật khẩu mới cần trùng nhau.')
      return
    }
    setBusy(true)
    setError(null)
    try {
      await api('/auth/change-password', { method: 'PUT', json: { currentPassword, newPassword } })
      onChanged()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <>
      <Heading eyebrow="Tài khoản" title="Đổi mật khẩu" description="Sau khi đổi mật khẩu, hệ thống sẽ yêu cầu đăng nhập lại." />
      <form className="panel form-panel stack" onSubmit={submit}>
        <Notice tone="error">{error}</Notice>
        <Field label="Mật khẩu hiện tại"><input name="currentPassword" type="password" autoComplete="current-password" required /></Field>
        <Field label="Mật khẩu mới"><input name="newPassword" type="password" autoComplete="new-password" minLength={8} required /></Field>
        <Field label="Nhập lại mật khẩu mới"><input name="confirmation" type="password" autoComplete="new-password" minLength={8} required /></Field>
        <div><button type="submit" className="button primary" disabled={busy}>Đổi mật khẩu</button></div>
      </form>
    </>
  )
}

function Workspace({ path, user, onSignOut, onChanged }) {
  const [chat, setChat] = useState({ messages: [], pendingQuestion: null, input: '' })
  const [ticketDraft, setTicketDraft] = useState(null)
  useEffect(() => {
    const clearDraft = () => { if (getHash() !== '/tickets/new') setTicketDraft(null) }
    window.addEventListener('hashchange', clearDraft)
    return () => window.removeEventListener('hashchange', clearDraft)
  }, [])
  function assistantTicket(draft) {
    setTicketDraft(draft)
    navigate('/tickets/new')
  }
  const admin = hasRole(user, 'ADMIN')
  const tech = hasRole(user, 'TECHNICIAN')
  const listLabel = admin ? 'Tất cả ticket' : tech ? 'Ticket được phép xem' : 'Yêu cầu của tôi'
  const operations = [
    ['/', 'Tổng quan', 'home'],
    ['/tickets', listLabel, 'tickets'],
    ...(tech ? [['/work', 'Công việc của tôi', 'work'], ['/queue', 'Hàng đợi', 'queue']] : []),
    ...(canRequestSupport(user) ? [['/tickets/new', 'Tạo yêu cầu', 'add'], ['/assistant', 'Trợ lý IT', 'tickets']] : []),
  ]
  const management = admin ? [
    ['/knowledge', 'Kho tri thức RAG', 'catalog'],
    ['/users', 'Người dùng', 'users'], ['/categories', 'Danh mục yêu cầu', 'catalog'],
    ['/departments', 'Phòng ban', 'department'], ['/reports', 'Báo cáo', 'report'],
  ] : []
  const account = [['/profile', 'Hồ sơ cá nhân', 'users'], ['/password', 'Đổi mật khẩu', 'lock']]
  const detail = path.match(/^\/tickets\/([1-9]\d*)(\/edit)?$/)
  const activePath = detail ? '/tickets' : path
  const route = [...operations, ...management, ...account].find(([url]) => url === activePath)
  const roleLabel = user.roles.map(role => roleNames[role.name] || role.name).join(' · ')

  let screen
  if (detail) screen = detail[2]
    ? <TicketForm key={path} user={user} id={detail[1]} navigate={navigate} />
    : <TicketDetail key={path} id={detail[1]} user={user} />
  else if (!route) screen = <Heading title="Không thể mở trang" description="Kiểm tra địa chỉ hoặc quyền truy cập của tài khoản." />
  else if (path === '/' || path === '/reports') screen = <Overview key={path} report={path === '/reports'} user={user} />
  else if (path === '/tickets/new') screen = <TicketForm user={user} navigate={navigate} draft={ticketDraft} onDraftConsumed={() => setTicketDraft(null)} />
  else if (path === '/assistant') screen = <Assistant chat={chat} setChat={setChat} onTicket={assistantTicket} />
  else if (path === '/knowledge' && admin) screen = <KnowledgeDocuments />
  else if (['/tickets', '/work', '/queue'].includes(path)) screen = <TicketList key={path} mode={path} user={user} title={route[1]} />
  else if (path === '/users') screen = <Users user={user} onChanged={onChanged} />
  else if (path === '/categories' || path === '/departments') screen = <Directory key={path} departments={path === '/departments'} />
  else if (path === '/profile') screen = <Profile />
  else screen = <Password onChanged={onChanged} />

  const links = items => items.map(([url, label, icon]) => (
    <a href={`#${url}`} key={url} aria-current={url === activePath ? 'page' : undefined}>
      <span className={`nav-icon icon-${icon}`} aria-hidden="true" />{label}
    </a>
  ))
  return (
    <div className="workspace">
      <aside className="sidebar">
        <a className="brand" href="#/"><span className="mark">IT</span><span>Helpdesk<span className="brand-sub">MANAGEMENT</span></span></a>
        <nav aria-label="Điều hướng chính">
          <p>Không gian làm việc</p>{links(operations)}
          {admin && <><p>Quản trị</p>{links(management)}</>}
        </nav>
        <nav className="account-nav" aria-label="Tài khoản">
          {links(account)}
          <button onClick={onSignOut}><span className="nav-icon icon-exit" aria-hidden="true" />Đăng xuất</button>
        </nav>
      </aside>
      <div className="workspace-body">
        <header className="topbar">
          <div className="breadcrumbs"><a href="#/">IT Helpdesk</a><span>/</span><strong>{route?.[1] || 'Trang hiện tại'}</strong></div>
          <a className="account" href="#/profile" aria-label={`Hồ sơ của ${user.fullName}`}><span className="avatar" aria-hidden="true">{avatarInitials(user)}</span><span><strong>{user.fullName}</strong><small>{roleLabel}</small></span></a>
        </header>
        <main className="main" key={path}>{screen}</main>
      </div>
    </div>
  )
}

export default function App() {
  const session = useSyncExternalStore(subscribeSession, getSession)
  const path = useSyncExternalStore(subscribeHash, getHash)
  const [notice, setNotice] = useState('')
  const [signingOut, setSigningOut] = useState(false)
  const [restoring, setRestoring] = useState(true)
  const [restoreError, setRestoreError] = useState(null)
  const [restoreAttempt, setRestoreAttempt] = useState(0)
  useEffect(() => {
    let active = true
    restoreSession().catch(error => {
      if (active) setRestoreError(error.message)
    }).finally(() => {
      if (active) setRestoring(false)
    })
    return () => { active = false }
  }, [restoreAttempt])
  async function logout() {
    if (signingOut) return
    setSigningOut(true)
    setNotice('')
    navigate('/')
    try {
      await signOut()
    } catch {
      setNotice('Đã thoát trên thiết bị này. Máy chủ chưa xác nhận thu hồi phiên.')
    } finally {
      setSigningOut(false)
    }
  }
  function reauthenticate() {
    setNotice('Vui lòng đăng nhập lại để tiếp tục.')
    navigate('/')
    clearSession()
  }
  if (!session && restoring) return <main className="login-content"><p role="status">Đang khôi phục phiên đăng nhập…</p></main>
  if (!session && restoreError) return <main className="login-content"><section className="panel login-form stack">
    <h1>Chưa thể khôi phục phiên</h1>
    <Notice tone="error">{restoreError}</Notice>
    <div className="actions"><button className="button primary" onClick={() => { setRestoreError(null); setRestoring(true); setRestoreAttempt(previous => previous + 1) }}>Thử lại</button><button className="button" onClick={() => { clearSession(); setRestoreError(null) }}>Đăng nhập lại</button></div>
  </section></main>
  if (!session) return <Login notice={notice} onSignedIn={() => setNotice('')} />
  return <Workspace key={session.user.id} path={path} user={session.user} onSignOut={logout} onChanged={reauthenticate} />
}
