import { useRef, useState } from 'react'
import { allPages, api, queryPath } from './api.js'
import { canRequestSupport, dateTime, priorityNames, statusNames, ticketPermissions, useResource } from './helpdesk.js'
import { Badge, Dialog, Field, Heading, Notice, Pagination, Resource } from './ui.jsx'
import { useLiveComments, useVisibleCommentsRead } from './useLiveComments.js'

const stateActions = {
  ASSIGNED: [['IN_PROGRESS', 'Bắt đầu xử lý']],
  IN_PROGRESS: [['WAITING_FOR_USER', 'Yêu cầu thêm thông tin'], ['COMPLETED', 'Hoàn tất']],
  WAITING_FOR_USER: [['IN_PROGRESS', 'Tiếp tục xử lý']],
}

export function TicketDetail({ id, user }) {
  const base = `/tickets/${id}`
  const result = useResource(base, async signal => (await api(base, { signal })).data)
  return (
    <>
      <a className="text-link back-link" href="#/tickets">← Quay lại danh sách</a>
      <Resource result={result}>{ticket => <TicketView initial={ticket} base={base} user={user} />}</Resource>
    </>
  )
}

function TicketView({ initial, base, user }) {
  const [ticket, setTicket] = useState(initial)
  const [modal, setModal] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [feedback, setFeedback] = useState('')
  const [revision, setRevision] = useState(0)
  const [historyRefresh, setHistoryRefresh] = useState(0)
  const [commentPage, setCommentPage] = useState(0)
  const [unreadCount, setUnreadCount] = useState(0)
  const [commentRefresh, setCommentRefresh] = useState(0)
  const commentsSection = useRef(null)
  const latestComment = useRef(null)
  const ticketRequest = useRef(0)
  const access = ticketPermissions(user, ticket)

  async function submitAction({ suffix, json }) {
    if (busy) return false
    setBusy(true)
    setError(null)
    setFeedback('')
    try {
      const { data } = await api(`${base}${suffix}`, { method: 'PATCH', json })
      ticketRequest.current += 1
      setTicket(data)
      setRevision(current => current + 1)
      setModal(null)
      setFeedback('Đã cập nhật ticket.')
      return true
    } catch (failure) {
      setError(failure)
      return false
    } finally {
      setBusy(false)
    }
  }

  async function refreshTicketAndHistory() {
    const request = ++ticketRequest.current
    setRevision(current => current + 1)
    const { data } = await api(base)
    if (request === ticketRequest.current) setTicket(data)
  }

  async function syncTicket() {
    setCommentPage(0)
    setCommentRefresh(value => value + 1)
    commentsSection.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    setBusy(true)
    setFeedback('')
    try {
      await refreshTicketAndHistory()
      setError(null)
      setModal(null)
      setFeedback('Đã tải trạng thái mới.')
    } catch (failure) {
      setError(failure)
    } finally {
      setBusy(false)
    }
  }

  function open(action) {
    setError(null)
    setModal(action)
  }

  function receiveComments(snapshot) {
    const changed = JSON.stringify(ticket) !== JSON.stringify(snapshot.ticket)
    setTicket(current => JSON.stringify(current) === JSON.stringify(snapshot.ticket) ? current : snapshot.ticket)
    if (changed || latestComment.current !== null && latestComment.current !== snapshot.latestId) {
      setHistoryRefresh(value => value + 1)
    }
    latestComment.current = snapshot.latestId
    return true
  }

  if (!access.view) return (
    <>
      <Heading eyebrow={ticket.ticketCode} title="Đã bàn giao ticket" description={`Người phụ trách mới: ${ticket.assignee?.fullName || 'Chưa phân công'}`} />
      <Notice tone="success">Ticket đã được chuyển sang công việc của người nhận.</Notice>
      <a className="button primary" href="#/work">Quay lại công việc của tôi</a>
    </>
  )

  return (
    <>
      <Heading eyebrow={ticket.ticketCode} title={ticket.title} description={`Tạo lúc ${dateTime(ticket.createdAt)} · ${ticket.requester.fullName}`}>
        <button type="button" className="button" disabled={busy} aria-label={unreadCount ? `Tải lại ticket, ${unreadCount} bình luận chưa đọc` : 'Tải lại ticket'} onClick={() => void syncTicket()}>Tải lại ticket{unreadCount > 0 && <span className="unread-count" aria-live="polite">{unreadCount}</span>}</button>
        {access.edit && <a className="button" href={`#${base}/edit`}>Chỉnh sửa</a>}
        {access.claim && <button className="button primary" disabled={busy} onClick={() => void submitAction({ suffix: '/assignee', json: { assigneeId: user.id } })}>Tự nhận</button>}
        {access.assign && <button className="button" disabled={busy} onClick={() => open({ type: 'assignment' })}>
          {ticket.assignee ? 'Bàn giao' : 'Phân công'}
        </button>}
        {access.admin && ticket.status === 'ASSIGNED' && <button className="button" disabled={busy} onClick={() => open({ type: 'unassign' })}>Bỏ phân công</button>}
        {access.support && (stateActions[ticket.status] || []).map(([status, label]) => (
          <button className={`button ${status === 'WAITING_FOR_USER' ? '' : 'primary'}`} key={status}
            disabled={busy} onClick={() => open({ type: 'status', status, label })}>{label}</button>
        ))}
        {access.cancel && <button className="button danger" disabled={busy} onClick={() => open({ type: 'status', status: 'CANCELLED', label: 'Hủy ticket' })}>Hủy ticket</button>}
      </Heading>
      <div className="ticket-labels"><Badge value={ticket.status} /><Badge value={ticket.priority} kind="priority" /></div>
      {!modal && error && <Notice tone="error">{error.message}{error.status === 409 && <> <button className="text-link" disabled={busy} onClick={() => void syncTicket()}>Tải trạng thái mới</button></>}</Notice>}
      <Notice tone="success">{feedback}</Notice>
      {access.terminal && <Notice>Ticket đã kết thúc và ở chế độ chỉ đọc. {canRequestSupport(user) && <a className="text-link" href="#/tickets/new">Tạo yêu cầu mới</a>}</Notice>}
      <div className="detail-layout">
        <div className="stack">
          <section className="panel"><h2>Mô tả yêu cầu</h2><p className="preserve">{ticket.description}</p></section>
          <Discussion base={base} ticket={ticket} userId={user.id} access={access} revision={revision + commentRefresh} page={commentPage} onPage={setCommentPage} enabled={!busy} modalOpen={Boolean(modal)} sectionRef={commentsSection} onSnapshot={receiveComments} onUnread={setUnreadCount} onComment={refreshTicketAndHistory} />
        </div>
        <aside className="stack">
          <section className="panel">
            <h2>Thông tin ticket</h2>
            <dl className="metadata">
              <div><dt>Danh mục</dt><dd>{ticket.category.name}</dd></div>
              <div><dt>Người yêu cầu</dt><dd>{ticket.requester.fullName}</dd></div>
              <div><dt>Người phụ trách</dt><dd>{ticket.assignee?.fullName || 'Chưa phân công'}</dd></div>
              <div><dt>Hạn xử lý</dt><dd>{dateTime(ticket.dueAt)}</dd></div>
              {ticket.firstRespondedAt && <div><dt>Phản hồi đầu tiên</dt><dd>{dateTime(ticket.firstRespondedAt)}</dd></div>}
              {ticket.resolvedAt && <div><dt>Hoàn tất lúc</dt><dd>{dateTime(ticket.resolvedAt)}</dd></div>}
            </dl>
          </section>
          <History base={base} revision={revision + historyRefresh} />
        </aside>
      </div>
      {modal && <TicketAction action={modal} base={base} busy={busy} error={error} onClose={() => {
        setModal(null)
        setError(null)
      }} onSubmit={submitAction} onSync={syncTicket} />}
    </>
  )
}

function Discussion({ base, ticket, userId, access, revision, page, onPage, enabled, modalOpen, sectionRef, onSnapshot, onUnread, onComment }) {
  const [internal, setInternal] = useState(false)
  const [drafts, setDrafts] = useState({ public: '', internal: '' })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [info, setInfo] = useState('')
  const result = useLiveComments({ base, userId, page, revision, enabled: enabled && !busy, onSnapshot, onUnread })
  const visibleMarker = useRef(null)
  const response = result.response
  useVisibleCommentsRead(visibleMarker, response?.sync.latestId || '0', page === 0 && Boolean(response) && !modalOpen, result.markRead)
  const isInternal = internal && access.support
  const mode = isInternal ? 'internal' : 'public'

  async function submit(event) {
    event.preventDefault()
    const content = drafts[mode].trim()
    if (!content || busy) return
    setBusy(true)
    setError('')
    setInfo('')
    try {
      await api(`${base}/comments`, { method: 'POST', json: { content, isInternal } })
      setDrafts(values => ({ ...values, [mode]: '' }))
      onPage(0)
      setInfo(isInternal ? 'Đã lưu ghi chú nội bộ.' : 'Đã gửi phản hồi.')
      try {
        await onComment()
      } catch {
        setError('Đã lưu nội dung. Chưa đồng bộ được trạng thái ticket.')
      }
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="panel stack" ref={sectionRef} style={{ scrollMarginTop: 16 }}>
      <div className="discussion-heading"><h2>Trao đổi</h2>{result.connectionError && <small className="muted" role="status">Đang kết nối lại…</small>}</div>
      <Resource result={{ ...result, data: response }}>{response => (
        <>
          <span className="comments-read-marker" ref={visibleMarker} aria-hidden="true" />
          {!response.data.length && <p className="muted">Chưa có trao đổi.</p>}
          <ul className="comments">{response.data.map(comment => (
            <li key={comment.id} className={comment.isInternal ? 'internal-comment' : ''}>
              <div className="comment-heading"><strong>{comment.author?.fullName || 'Người dùng'}</strong>
                {comment.isInternal && <span className="badge badge-internal">Ghi chú nội bộ</span>}<time dateTime={comment.createdAt}>{dateTime(comment.createdAt)}</time></div>
              <p className="preserve">{comment.content}</p>
            </li>
          ))}</ul>
          {response.page.totalPages > 1 && <Pagination page={response.page} onPage={onPage} />}
        </>
      )}</Resource>
      <Notice tone="error">{error}</Notice>
      <Notice tone="success">{info}</Notice>
      {access.comment && <form className="reply stack" onSubmit={submit}>
        {access.support && <div className="segmented" role="group" aria-label="Loại nội dung">
          <button type="button" aria-pressed={!isInternal} disabled={busy} onClick={() => setInternal(false)}>Phản hồi công khai</button>
          <button type="button" aria-pressed={isInternal} disabled={busy} onClick={() => setInternal(true)}>Ghi chú nội bộ</button>
        </div>}
        <Field label={isInternal ? 'Nội dung ghi chú' : 'Phản hồi công khai'}>
          <textarea rows={3} value={drafts[mode]} disabled={busy} onChange={event => {
            const value = event.target.value
            setDrafts(previous => ({ ...previous, [mode]: value }))
          }} required />
        </Field>
        {isInternal && <small className="muted">Dành cho người có quyền hỗ trợ ticket.</small>}
        {!isInternal && access.own && ticket.status === 'WAITING_FOR_USER' && <small className="muted">Phản hồi sẽ đưa ticket về trạng thái Đang xử lý.</small>}
        <div className="form-actions"><button className="button primary" type="submit" disabled={busy || !drafts[mode].trim()}>{isInternal ? 'Lưu ghi chú' : 'Gửi phản hồi'}</button></div>
      </form>}
    </section>
  )
}

const historyLabels = {
  CREATED: 'Tạo yêu cầu', ASSIGNED: 'Cập nhật kỹ thuật viên phụ trách', UNASSIGNED: 'Bỏ phân công',
}
const changedFields = { title: 'tiêu đề', description: 'mô tả', category_id: 'danh mục', priority: 'ưu tiên', due_at: 'hạn xử lý' }
function historyTitle(entry) {
  if (entry.action === 'STATUS_CHANGED') return `Chuyển sang ${statusNames[entry.newValue] || entry.newValue}`
  if (entry.fieldName === 'priority') return `Đổi ưu tiên sang ${priorityNames[entry.newValue] || entry.newValue}`
  if (entry.action === 'UPDATED') return `Cập nhật ${changedFields[entry.fieldName] || 'thông tin ticket'}`
  return historyLabels[entry.action] || entry.action
}

function History({ base, revision }) {
  const [page, setPage] = useState(0)
  const path = queryPath(`${base}/history`, { page, size: 8, sort: 'createdAt,desc' })
  const result = useResource(`${revision}:${path}`, signal => api(path, { signal }))
  return (
    <section className="panel">
      <h2>Lịch sử hoạt động</h2>
      <Resource result={result}>{response => (
        <>
          {!response.data.length && <p className="muted">Chưa có hoạt động.</p>}
          <ol className="timeline">{response.data.map(entry => (
            <li key={entry.id}>
              <strong>{historyTitle(entry)}</strong>
              <small>{entry.actor?.fullName || 'Hệ thống'} · {dateTime(entry.createdAt)}</small>
              {entry.description && <p className="preserve">{entry.description}</p>}
            </li>
          ))}</ol>
          {response.page.totalPages > 1 && <Pagination page={response.page} onPage={setPage} />}
        </>
      )}</Resource>
    </section>
  )
}

function AssigneeSelect({ base, busy }) {
  const result = useResource(`${base}/assignees`, signal => allPages(`${base}/assignees`, { sort: 'fullName,asc' }, signal))
  return <Resource result={result}>{people => (
    <Field label="Kỹ thuật viên *">
      <select name="assigneeId" required defaultValue="" disabled={busy || !people.length}>
        <option value="">{people.length ? 'Chọn kỹ thuật viên' : 'Không có kỹ thuật viên khác đang hoạt động'}</option>
        {people.map(person => <option key={person.id} value={person.id}>{person.fullName}{person.department?.name ? ` · ${person.department.name}` : ''}</option>)}
      </select>
    </Field>
  )}</Resource>
}

function TicketAction({ action, base, busy, error, onClose, onSubmit, onSync }) {
  const [validation, setValidation] = useState('')
  const assigning = action.type === 'assignment'
  const unassigning = action.type === 'unassign'
  const cancelling = action.status === 'CANCELLED'
  const waiting = action.status === 'WAITING_FOR_USER'
  const title = assigning ? 'Chọn kỹ thuật viên phụ trách' : unassigning ? 'Bỏ phân công' : action.label
  function submit(event) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setValidation('')
    if (assigning || unassigning) {
      const assigneeId = unassigning ? null : form.get('assigneeId')?.trim()
      if (!unassigning && !/^[1-9]\d{0,17}$/.test(assigneeId || '')) {
        setValidation('Chọn kỹ thuật viên nhận bàn giao.')
        return
      }
      void onSubmit({ suffix: '/assignee', json: { assigneeId } })
      return
    }
    const reason = form.get('reason').trim()
    if ((cancelling || waiting) && !reason) {
      setValidation(cancelling ? 'Nhập lý do hủy ticket.' : 'Nhập thông tin cần bổ sung.')
      return
    }
    void onSubmit({ suffix: '/status', json: { status: action.status, ...(reason ? { reason } : {}) } })
  }
  return (
    <Dialog title={title} onClose={onClose} busy={busy}>
      <form className="stack" onSubmit={submit}>
        {(validation || error) && <Notice tone="error">{validation || error?.message}{error?.status === 409 && <> <button type="button" className="text-link" disabled={busy} onClick={() => void onSync()}>Tải trạng thái mới</button></>}</Notice>}
        {assigning && <AssigneeSelect base={base} busy={busy} />}
        {unassigning && <p>Ticket sẽ trở về trạng thái Mới và hiện lại trong hàng đợi.</p>}
        {action.type === 'status' && <Field label={cancelling ? 'Lý do hủy *' : waiting ? 'Thông tin cần bổ sung *' : 'Ghi chú trạng thái (tùy chọn)'}>
          <textarea name="reason" rows={3} maxLength={500} required={cancelling || waiting} />
        </Field>}
        {waiting && <small className="muted">Thông tin này hiển thị trong lịch sử hoạt động của ticket.</small>}
        <div className="actions form-actions">
          <button type="button" className="button" onClick={onClose} disabled={busy}>Quay lại</button>
          <button type="submit" className={`button ${cancelling ? 'danger-fill' : 'primary'}`} disabled={busy}>{busy ? 'Đang lưu…' : 'Xác nhận'}</button>
        </div>
      </form>
    </Dialog>
  )
}
