import { useState } from 'react'
import { allPages, api, queryPath } from './api.js'
import { roleNames, useResource } from './helpdesk.js'
import { Dialog, Field, Heading, Notice, Pagination, Resource } from './ui.jsx'

function useAdminList(path) {
  const [page, setPage] = useState(0)
  const [filters, setFilters] = useState({ keyword: '', isActive: '' })
  const url = queryPath(path, { ...filters, page, size: 10 })
  const result = useResource(url, signal => api(url, { signal }))
  const filter = (name, value) => {
    setPage(0)
    setFilters(previous => ({ ...previous, [name]: value }))
  }
  return { result, filter, filters, setPage }
}

function DirectoryFilters({ list, label, children }) {
  const [keyword, setKeyword] = useState('')
  return (
    <form className="filters" onSubmit={event => {
      event.preventDefault()
      list.filter('keyword', keyword.trim())
    }}>
      <label className="search"><span className="sr-only">{label}</span><input placeholder={label} value={keyword} onChange={event => setKeyword(event.target.value)} /></label>
      <button className="button" type="submit">Tìm</button>
      <select aria-label="Trạng thái hoạt động" value={list.filters.isActive} onChange={event => list.filter('isActive', event.target.value)}>
        <option value="">Mọi trạng thái</option><option value="true">Đang hoạt động</option><option value="false">Ngừng hoạt động</option>
      </select>
      {children}
    </form>
  )
}

function ActiveBadge({ active }) {
  return <span className={`badge ${active ? 'badge-completed' : 'badge-cancelled'}`}>{active ? 'Hoạt động' : 'Ngừng hoạt động'}</span>
}

function AdminDialog({ title, onClose, onSave, execute, children, confirm = 'Lưu thay đổi', danger = false }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    setError(null)
    setBusy(true)
    try {
      await execute(form)
      onSave()
    } catch (failure) {
      setError(failure)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Dialog title={title} busy={busy} onClose={onClose}>
      <form className="stack" onSubmit={submit}>
        <Notice tone="error">{error?.message}</Notice>
        {typeof children === 'function' ? children(error?.fields || {}) : children}
        <div className="actions form-actions">
          <button type="button" className="button" disabled={busy} onClick={onClose}>Quay lại</button>
          <button type="submit" className={`button ${danger ? 'danger-fill' : 'primary'}`} disabled={busy}>{busy ? 'Đang lưu…' : confirm}</button>
        </div>
      </form>
    </Dialog>
  )
}

export function Users({ user, onChanged }) {
  const list = useAdminList('/users')
  const directory = useResource('user-directory-filters', async signal => {
    const [departments, roles] = await Promise.all([
      allPages('/departments', {}, signal),
      api('/roles', { signal }).then(response => response.data),
    ])
    return { departments, roles }
  })
  const [modal, setModal] = useState(null)
  const [feedback, setFeedback] = useState('')
  function saved() {
    const currentUser = modal?.person && String(modal.person.id) === String(user.id)
    if (currentUser && ['roles', 'status'].includes(modal.type)) {
      onChanged()
      return
    }
    setModal(null)
    setFeedback('Đã lưu thay đổi người dùng.')
    list.result.reload()
  }
  return (
    <>
      <Heading eyebrow="Quản trị" title="Người dùng" description="Quản lý tài khoản, phòng ban và vai trò hệ thống.">
        <button className="button primary" disabled={!directory.data} onClick={() => setModal({ type: 'create' })}>+ Thêm người dùng</button>
      </Heading>
      <Notice tone="success">{feedback}</Notice>
      {directory.error && <Notice tone="error">{directory.error.message} <button className="text-link" onClick={directory.reload}>Tải lại dữ liệu quản trị</button></Notice>}
      <section className="panel data-panel">
        <DirectoryFilters list={list} label="Tìm tên, email, tài khoản…">
          <select aria-label="Phòng ban" value={list.filters.departmentId || ''} disabled={!directory.data} onChange={event => list.filter('departmentId', event.target.value)}>
            <option value="">Mọi phòng ban</option>
            {directory.data?.departments.map(department => <option key={department.id} value={department.id}>{department.name}</option>)}
          </select>
          <select aria-label="Vai trò" value={list.filters.roleId || ''} disabled={!directory.data} onChange={event => list.filter('roleId', event.target.value)}>
            <option value="">Mọi vai trò</option>
            {directory.data?.roles.map(role => <option key={role.id} value={role.id}>{roleNames[role.name] || role.name}</option>)}
          </select>
        </DirectoryFilters>
        <Resource result={list.result}>{({ data, page }) => (
          <>
            {!data.length ? <p className="load-state">Chưa có người dùng phù hợp.</p> : <div className="table-scroll">
              <table>
                <thead><tr><th scope="col">Người dùng</th><th scope="col">Phòng ban</th><th scope="col">Vai trò</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
                <tbody>{data.map(person => (
                  <tr key={person.id}>
                    <td><strong>{person.fullName}</strong><small>{person.username} · {person.email}</small></td>
                    <td>{person.department?.name || '—'}</td>
                    <td>{person.roles.map(role => roleNames[role.name] || role.name).join(', ')}</td>
                    <td><ActiveBadge active={person.isActive} /></td>
                    <td><div className="row-actions">
                      <button className="text-link" disabled={!directory.data} onClick={() => setModal({ type: 'edit', person })}>Chỉnh sửa</button>
                      <button className="text-link" disabled={!directory.data} onClick={() => setModal({ type: 'roles', person })}>Vai trò</button>
                      <button className={`text-link ${person.isActive ? 'danger-text' : ''}`} onClick={() => setModal({ type: 'status', person })}>
                        {person.isActive ? 'Vô hiệu hóa' : 'Kích hoạt'}
                      </button>
                    </div></td>
                  </tr>
                ))}</tbody>
              </table>
            </div>}
            <Pagination page={page} onPage={list.setPage} />
          </>
        )}</Resource>
      </section>
      {modal && <UserModal {...modal} directory={directory.data} onSave={saved} onClose={() => setModal(null)} />}
    </>
  )
}

const roleIds = form => form.getAll('roleIds').map(Number)

function RoleFields({ roles, selected = [] }) {
  return (
    <fieldset className="role-fields"><legend>Vai trò *</legend>
      {roles.map(role => (
        <label className="checkbox" key={role.id}>
          <input name="roleIds" value={role.id} type="checkbox" defaultChecked={selected.some(item => item.id === role.id)} />
          {roleNames[role.name] || role.name}
        </label>
      ))}
    </fieldset>
  )
}

function UserModal({ type, person, directory, onSave, onClose }) {
  const base = person ? `/users/${person.id}` : '/users'
  if (type === 'status') {
    const label = person.isActive ? 'Vô hiệu hóa' : 'Kích hoạt'
    return <AdminDialog title={`${label} tài khoản`} confirm={label} danger={person.isActive} onSave={onSave} onClose={onClose}
      execute={() => api(`${base}/status`, { method: 'PATCH', json: { isActive: !person.isActive } })}>
      <p>{label} tài khoản của {person.fullName}?</p>
      {person.isActive && <p>Phiên đăng nhập của tài khoản sẽ bị thu hồi.</p>}
    </AdminDialog>
  }
  if (type === 'roles') return (
    <AdminDialog title={`Vai trò · ${person.fullName}`} onSave={onSave} onClose={onClose}
      execute={form => api(`${base}/roles`, { method: 'PUT', json: { roleIds: roleIds(form) } })}>
      <RoleFields roles={directory.roles} selected={person.roles} />
    </AdminDialog>
  )
  async function save(form) {
    const json = {
      fullName: form.get('fullName').trim(), username: form.get('username').trim(),
      email: form.get('email').trim(), phone: form.get('phone').trim() || null,
      departmentId: Number(form.get('departmentId')),
    }
    if (!json.fullName || !json.username) throw new Error('Nhập họ tên và tên đăng nhập.')
    if (!person) {
      json.password = form.get('password')
      json.roleIds = roleIds(form)
    }
    await api(base, { method: person ? 'PATCH' : 'POST', json })
  }
  return (
    <AdminDialog title={person ? 'Chỉnh sửa người dùng' : 'Thêm người dùng'} onSave={onSave} onClose={onClose} execute={save}>
      {fields => <>
        <div className="form-grid">
          <Field label="Họ và tên *" error={fields.fullName}><input name="fullName" defaultValue={person?.fullName} maxLength={150} required /></Field>
          <Field label="Tên đăng nhập *" error={fields.username}><input name="username" defaultValue={person?.username} maxLength={50} required /></Field>
          <Field label="Email *" error={fields.email}><input name="email" type="email" defaultValue={person?.email} maxLength={150} required /></Field>
          <Field label="Điện thoại" error={fields.phone}><input name="phone" type="tel" defaultValue={person?.phone || ''} maxLength={20} /></Field>
        </div>
        <Field label="Phòng ban *" error={fields.departmentId}><select name="departmentId" defaultValue={person?.department?.id || ''} required>
          <option value="">Chọn phòng ban</option>
          {directory.departments.filter(item => item.isActive || item.id === person?.department?.id)
            .map(department => <option key={department.id} value={department.id}>{department.name}</option>)}
        </select></Field>
        {!person && <>
          <Field label="Mật khẩu khởi tạo *" error={fields.password}><input name="password" type="password" autoComplete="new-password" minLength={8} required /></Field>
          <RoleFields roles={directory.roles} />
        </>}
      </>}
    </AdminDialog>
  )
}

export function Directory({ departments }) {
  const label = departments ? 'Phòng ban' : 'Danh mục yêu cầu'
  const singular = departments ? 'phòng ban' : 'danh mục'
  const path = departments ? '/departments' : '/categories'
  const list = useAdminList(path)
  const [modal, setModal] = useState(null)
  const [feedback, setFeedback] = useState('')
  const item = modal?.item
  async function save(form) {
    const json = { code: form.get('code').trim(), name: form.get('name').trim(), description: form.get('description').trim() || null, isActive: form.has('isActive') }
    if (!json.code || !json.name) throw new Error('Nhập mã và tên.')
    await api(item ? `${path}/${item.id}` : path, { method: item ? 'PATCH' : 'POST', json })
  }
  return (
    <>
      <Heading eyebrow="Quản trị" title={label} description={departments ? 'Quản lý các đơn vị được gán cho tài khoản.' : 'Danh mục dùng để phân loại yêu cầu hỗ trợ.'}>
        <button className="button primary" onClick={() => setModal({})}>+ Thêm {singular}</button>
      </Heading>
      <Notice tone="success">{feedback}</Notice>
      <section className="panel data-panel">
        <DirectoryFilters list={list} label="Tìm mã hoặc tên…" />
        <Resource result={list.result}>{({ data, page }) => (
          <>
            {!data.length ? <p className="load-state">Chưa có dữ liệu phù hợp.</p> : <div className="table-scroll">
              <table>
                <thead><tr><th scope="col">Mã</th><th scope="col">Tên</th><th scope="col">Mô tả</th><th scope="col">Trạng thái</th>{departments && <th scope="col">Thao tác</th>}</tr></thead>
                <tbody>{data.map(entry => (
                  <tr key={entry.id}>
                    <td className="mono">{entry.code}</td><td><strong>{entry.name}</strong></td>
                    <td>{entry.description || '—'}</td><td><ActiveBadge active={entry.isActive} /></td>
                    {departments && <td><button className="text-link" onClick={() => setModal({ item: entry })}>Chỉnh sửa</button></td>}
                  </tr>
                ))}</tbody>
              </table>
            </div>}
            <Pagination page={page} onPage={list.setPage} />
          </>
        )}</Resource>
      </section>
      {modal && <AdminDialog title={item ? `Chỉnh sửa ${singular}` : `Thêm ${singular}`} onClose={() => setModal(null)} execute={save} onSave={() => {
        setModal(null)
        setFeedback(`Đã lưu ${singular}.`)
        list.result.reload()
      }}>
        {fields => <>
          <Field label="Mã *" error={fields.code}><input name="code" defaultValue={item?.code} maxLength={30} required /></Field>
          <Field label="Tên *" error={fields.name}><input name="name" defaultValue={item?.name} maxLength={departments ? 150 : 120} required /></Field>
          <Field label="Mô tả" error={fields.description}><textarea name="description" rows={3} defaultValue={item?.description || ''} /></Field>
          <label className="checkbox"><input name="isActive" type="checkbox" defaultChecked={item?.isActive ?? true} />Đang hoạt động</label>
        </>}
      </AdminDialog>}
    </>
  )
}
