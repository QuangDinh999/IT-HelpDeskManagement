import { useEffect, useRef } from 'react'
import { priorityNames, statusNames } from './helpdesk.js'

export function Badge({ value, kind = 'status' }) {
  const labels = kind === 'priority' ? priorityNames : statusNames
  return <span className={`badge badge-${value.toLowerCase()}`}>{labels[value] || value}</span>
}

export function Notice({ children, tone = 'info' }) {
  if (!children) return null
  return <div className={`notice notice-${tone}`} role={tone === 'error' ? 'alert' : 'status'}>{children}</div>
}

export function Resource({ result, children }) {
  if (result.loading) return <p className="load-state" role="status">Đang tải dữ liệu…</p>
  if (result.error) return (
    <div className="load-state">
      <Notice tone="error">{result.error.message}</Notice>
      <button className="button" onClick={result.reload}>Thử lại</button>
    </div>
  )
  return children(result.data)
}

export function Heading({ eyebrow, title, description, children }) {
  return (
    <header className="page-heading">
      <div>
        {eyebrow && <div className="eyebrow">{eyebrow}</div>}
        <h1>{title}</h1>
        {description && <p>{description}</p>}
      </div>
      {children && <div className="actions">{children}</div>}
    </header>
  )
}

export function Field({ label, error, children }) {
  return <label className="field"><span>{label}</span>{children}{error && <small className="field-error">{error}</small>}</label>
}

export function Options({ values }) {
  return Object.entries(values).map(([value, label]) => <option key={value} value={value}>{label}</option>)
}

export function Pagination({ page, onPage }) {
  return (
    <div className="pagination">
      <span>{page.totalElements} kết quả · Trang {page.totalPages ? page.number + 1 : 0}/{page.totalPages}</span>
      <div className="actions">
        <button className="button" disabled={page.number === 0} onClick={() => onPage(page.number - 1)}>Trước</button>
        <button className="button" disabled={page.number + 1 >= page.totalPages} onClick={() => onPage(page.number + 1)}>Sau</button>
      </div>
    </div>
  )
}

export function Dialog({ title, onClose, busy = false, children }) {
  const ref = useRef(null)
  useEffect(() => {
    const dialog = ref.current
    dialog.showModal()
    return () => dialog.close()
  }, [])
  return (
    <dialog ref={ref} className="dialog" aria-label={title} onCancel={event => {
      event.preventDefault()
      if (!busy) onClose()
    }}>
      <header className="dialog-header">
        <h2>{title}</h2>
        <button type="button" className="icon-button" aria-label="Đóng" disabled={busy} onClick={onClose}>×</button>
      </header>
      {children}
    </dialog>
  )
}
