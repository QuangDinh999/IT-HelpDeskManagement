import { useState } from 'react'
import { allPages, api } from './api.js'
import { hasRole, priorityNames, ticketPermissions, useResource } from './helpdesk.js'
import { Field, Heading, Notice, Options, Resource } from './ui.jsx'

export function TicketForm({ id, user, navigate, draft, onDraftConsumed }) {
  const result = useResource(id || 'new', async signal => {
    const [categories, ticket] = await Promise.all([
      allPages('/categories', { isActive: true }, signal),
      id ? api(`/tickets/${id}`, { signal }).then(response => response.data) : null,
    ])
    return { categories, ticket }
  })
  return (
    <>
      <Heading eyebrow="Yêu cầu hỗ trợ" title={id ? 'Cập nhật yêu cầu' : 'Tạo yêu cầu hỗ trợ'}
        description={id ? 'Cập nhật thông tin và mức ưu tiên của ticket.' : 'Cung cấp thông tin để kỹ thuật viên xác định và xử lý sự cố.'} />
      <section className="panel form-panel">
        <Resource result={result}>{data => <TicketEditor {...data} user={user} navigate={navigate} draft={draft} onDraftConsumed={onDraftConsumed} />}</Resource>
      </section>
    </>
  )
}

function TicketEditor({ categories, ticket, user, navigate, draft, onDraftConsumed }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [fields, setFields] = useState({})
  const permissions = ticket ? ticketPermissions(user, ticket) : null
  const allowUrgent = ticket ? permissions.admin || ticket.priority === 'URGENT' : hasRole(user, 'ADMIN')
  const options = allowUrgent ? priorityNames : { LOW: priorityNames.LOW, MEDIUM: priorityNames.MEDIUM, HIGH: priorityNames.HIGH }
  const choices = ticket && !categories.some(item => item.id === ticket.category.id) ? [ticket.category, ...categories] : categories

  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    const json = {
      title: form.get('title').trim(), description: form.get('description').trim(),
      categoryId: Number(form.get('categoryId')), priority: form.get('priority'),
    }
    const validation = {}
    if (!json.title) validation.title = 'Nhập tiêu đề yêu cầu.'
    if (!json.description) validation.description = 'Nhập mô tả sự cố.'
    if (!json.categoryId) validation.categoryId = 'Chọn danh mục.'
    setFields(validation)
    setError(null)
    if (Object.keys(validation).length) return

    if (ticket && permissions.admin) {
      const due = form.get('dueAt')
      if ((due || '') !== localDateInput(ticket.dueAt)) json.dueAt = due ? new Date(due).toISOString() : null
    }
    setBusy(true)
    try {
      const path = ticket ? `/tickets/${ticket.id}` : '/tickets'
      const { data } = await api(path, { method: ticket ? 'PATCH' : 'POST', json })
      onDraftConsumed?.()
      navigate(`/tickets/${data.id}`)
    } catch (failure) {
      setError(failure.message)
      setFields(failure.fields || {})
    } finally {
      setBusy(false)
    }
  }

  if (ticket && !permissions.edit) return <Notice tone="error">Bạn không có quyền chỉnh sửa thông tin ticket này. <a className="text-link" href={`#/tickets/${ticket.id}`}>Quay lại ticket</a></Notice>
  return (
    <form className="stack" onSubmit={submit}>
      <h2>Thông tin yêu cầu</h2>
      {!choices.length && <Notice>Hiện chưa có danh mục đang hoạt động.</Notice>}
      <Notice tone="error">{error}</Notice>
      <Field label="Tiêu đề yêu cầu *" error={fields.title}><input name="title" defaultValue={ticket?.title ?? draft?.title} maxLength={200} required placeholder="Ví dụ: Không thể kết nối VPN" /></Field>
      <div className="form-grid">
        <Field label="Danh mục *" error={fields.categoryId}><select name="categoryId" defaultValue={ticket?.category.id ?? ''} required>
          <option value="">Chọn danh mục</option>
          {choices.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}
        </select></Field>
        <Field label="Mức ưu tiên *" error={fields.priority}><select name="priority" defaultValue={ticket?.priority || 'MEDIUM'} required><Options values={options} /></select></Field>
      </div>
      <Field label="Mô tả chi tiết *" error={fields.description}><textarea name="description" defaultValue={ticket?.description ?? draft?.description} rows={7} required placeholder="Mô tả sự cố, thời điểm xuất hiện và thông báo lỗi…" /></Field>
      {permissions?.admin && <Field label="Hạn xử lý" error={fields.dueAt}><input name="dueAt" type="datetime-local" defaultValue={localDateInput(ticket.dueAt)} /></Field>}
      <div className="actions form-actions">
        <a className="button" href={ticket ? `#/tickets/${ticket.id}` : '#/tickets'}>Quay lại</a>
        <button type="submit" className="button primary" disabled={busy || !choices.length}>{busy ? 'Đang lưu…' : ticket ? 'Lưu thay đổi' : 'Gửi yêu cầu'}</button>
      </div>
    </form>
  )
}

function localDateInput(value) {
  if (!value) return ''
  const date = new Date(value)
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}
