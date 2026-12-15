import { useState } from 'react'
import { allPages, api, queryPath } from './api.js'
import { canRequestSupport, dateTime, priorityNames, statusNames, useResource } from './helpdesk.js'
import { Badge, Field, Heading, Notice, Options, Pagination, Resource } from './ui.jsx'
import { useTicketUnread } from './useTicketUnread.js'

function TicketTable({ rows, user }) {
  const unread = useTicketUnread(rows, user.id)
  if (!rows.length) return <p className="load-state">Chưa có ticket phù hợp.</p>
  return (
    <>
      {unread.error && <div className="section-body"><Notice tone="error">Chưa cập nhật được số bình luận chưa đọc. <button className="text-link" onClick={unread.retry}>Thử lại</button></Notice></div>}
    <div className="table-scroll">
      <table className="ticket-table">
        <thead><tr>
          <th scope="col">Mã ticket</th><th scope="col">Yêu cầu</th><th scope="col">Trạng thái</th>
          <th scope="col">Ưu tiên</th><th scope="col">Phụ trách</th><th scope="col">Ngày tạo</th>
        </tr></thead>
        <tbody>{rows.map(ticket => (
          <tr key={ticket.id}>
            <td><a className="mono ticket-code" href={`#/tickets/${ticket.id}`}>{ticket.ticketCode}</a></td>
            <td><div className="ticket-title-row"><a className="ticket-name" href={`#/tickets/${ticket.id}`}>{ticket.title}</a>
              {unread.counts[ticket.id] > 0 && <a className="ticket-unread" href={`#/tickets/${ticket.id}`} aria-label={`${ticket.ticketCode}, ${unread.counts[ticket.id]} bình luận chưa đọc`}><span className="unread-count">{unread.counts[ticket.id]}</span><span>chưa đọc</span></a>}
            </div><small>{ticket.category.name}</small></td>
            <td><Badge value={ticket.status} /></td>
            <td><Badge value={ticket.priority} kind="priority" /></td>
            <td><span className="mobile-field-label">Phụ trách</span>{ticket.assignee?.fullName || 'Chưa phân công'}</td>
            <td className="nowrap"><span className="mobile-field-label">Ngày tạo</span>{dateTime(ticket.createdAt)}</td>
          </tr>
        ))}</tbody>
      </table>
    </div>
    </>
  )
}

const initialFilters = { keyword: '', status: '', priority: '', categoryId: '', sort: 'createdAt,desc' }

export function TicketList({ mode, user, title }) {
  const [filters, setFilters] = useState(initialFilters)
  const [keyword, setKeyword] = useState('')
  const [page, setPage] = useState(0)
  const queue = mode === '/queue'
  const path = queryPath('/tickets', {
    ...filters, page, size: 10,
    ...(queue ? { status: 'NEW' } : {}),
    ...(mode === '/work' ? { assigneeId: user.id } : {}),
  })
  const result = useResource(path, signal => api(path, { signal }))
  const categories = useResource('category-filter', signal => allPages('/categories', { isActive: true }, signal))
  function filter(name, value) {
    setPage(0)
    setFilters(current => ({ ...current, [name]: value }))
  }
  return (
    <>
      <Heading eyebrow="Không gian làm việc" title={title} description={queue
        ? 'Các yêu cầu mới chưa có kỹ thuật viên phụ trách.'
        : 'Tìm kiếm và theo dõi các yêu cầu hỗ trợ trong phạm vi tài khoản.'}>
        {canRequestSupport(user) && <a className="button primary" href="#/tickets/new">+ Tạo yêu cầu</a>}
      </Heading>
      <section className="panel data-panel" aria-label={title}>
        <form className="filters" onSubmit={event => {
          event.preventDefault()
          filter('keyword', keyword.trim())
        }}>
          <label className="search"><span className="sr-only">Tìm ticket</span><input placeholder="Tìm mã hoặc tiêu đề…" value={keyword} onChange={event => setKeyword(event.target.value)} /></label>
          <button className="button" type="submit">Tìm</button>
          {!queue && <select aria-label="Trạng thái" value={filters.status} onChange={event => filter('status', event.target.value)}>
            <option value="">Mọi trạng thái</option><Options values={statusNames} />
          </select>}
          <select aria-label="Mức ưu tiên" value={filters.priority} onChange={event => filter('priority', event.target.value)}>
            <option value="">Mọi mức ưu tiên</option><Options values={priorityNames} />
          </select>
          <select aria-label="Danh mục" disabled={!categories.data} value={filters.categoryId} onChange={event => filter('categoryId', event.target.value)}>
            <option value="">Mọi danh mục</option>{categories.data?.map(category => <option value={category.id} key={category.id}>{category.name}</option>)}
          </select>
          <select aria-label="Sắp xếp" value={filters.sort} onChange={event => filter('sort', event.target.value)}>
            <option value="createdAt,desc">Mới nhất</option><option value="createdAt,asc">Cũ nhất</option>
            <option value="updatedAt,desc">Vừa cập nhật</option><option value="title,asc">Tiêu đề A–Z</option>
          </select>
        </form>
        {categories.error && <div className="section-body"><Notice tone="error">Chưa tải được bộ lọc danh mục. <button className="text-link" onClick={categories.reload}>Tải lại</button></Notice></div>}
        <Resource result={result}>{response => (
          <>
            <TicketTable rows={response.data} user={user} />
            <Pagination page={response.page} onPage={setPage} />
          </>
        )}</Resource>
      </section>
    </>
  )
}

function reportDates({ from, to }) {
  return {
    createdFrom: from ? new Date(`${from}T00:00:00`).toISOString() : '',
    createdTo: to ? new Date(`${to}T23:59:59.999`).toISOString() : '',
  }
}

export function Overview({ report, user }) {
  const [dates, setDates] = useState({ from: '', to: '' })
  const [error, setError] = useState('')
  const dateParams = reportDates(dates)
  const result = useResource(JSON.stringify(dateParams), async signal => {
    const [recent, ...totals] = await Promise.all([
      api(queryPath('/tickets', { ...dateParams, size: 5 }), { signal }),
      ...Object.keys(statusNames).map(status => api(queryPath('/tickets', { ...dateParams, status, size: 1 }), { signal })),
    ])
    return { recent, counts: Object.fromEntries(Object.keys(statusNames).map((status, index) => [status, totals[index].page.totalElements])) }
  })
  return (
    <>
      <Heading eyebrow={report ? 'Quản trị' : 'Không gian làm việc'} title={report ? 'Báo cáo ticket' : 'Tổng quan'}
        description={report ? 'Số lượng yêu cầu theo trạng thái và ngày tạo.' : 'Theo dõi tiến độ và các yêu cầu mới nhất trong phạm vi tài khoản.'}>
        {!report && canRequestSupport(user) && <a className="button primary" href="#/tickets/new">+ Tạo yêu cầu</a>}
      </Heading>
      {report && <form className="panel filters report-filters" onSubmit={event => {
        event.preventDefault()
        const form = new FormData(event.currentTarget)
        const values = { from: form.get('from'), to: form.get('to') }
        if (values.from && values.to && values.from > values.to) {
          setError('Ngày kết thúc phải từ ngày bắt đầu trở đi.')
          return
        }
        setError('')
        setDates(values)
      }}>
        <Field label="Từ ngày"><input name="from" type="date" /></Field>
        <Field label="Đến ngày"><input name="to" type="date" /></Field>
        <button className="button primary" type="submit">Áp dụng</button>
        <button className="button" type="reset" onClick={() => {
          setError('')
          setDates({ from: '', to: '' })
        }}>Xóa bộ lọc</button>
        <Notice tone="error">{error}</Notice>
      </form>}
      <Resource result={result}>{({ recent, counts }) => (
        <>
          <div className="metrics">
            {[
              ['Tổng ticket', recent.page.totalElements, 'total'],
              ['Mới', counts.NEW, 'new'],
              ['Đang xử lý', counts.IN_PROGRESS, 'in_progress'],
              ['Chờ người dùng', counts.WAITING_FOR_USER, 'waiting_for_user'],
              ['Hoàn tất', counts.COMPLETED, 'completed'],
            ].map(([label, value, kind]) => (
              <section className={`panel metric metric-${kind}`} key={kind}><h2>{label}</h2><strong>{value}</strong></section>
            ))}
          </div>
          {report && <section className="panel status-breakdown">
            <h2>Phân bổ theo trạng thái</h2>
            {Object.entries(counts).map(([status, count]) => (
              <div className="breakdown-row" key={status}>
                <Badge value={status} /><meter aria-label={statusNames[status]} value={count} max={Math.max(1, recent.page.totalElements)} /><strong>{count}</strong>
              </div>
            ))}
          </section>}
          <section className="panel data-panel">
            <div className="section-header"><h2>Yêu cầu gần đây</h2><a className="text-link" href="#/tickets">Xem danh sách →</a></div>
            <TicketTable rows={recent.data} user={user} />
          </section>
        </>
      )}</Resource>
    </>
  )
}
