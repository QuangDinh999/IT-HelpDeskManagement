import { useEffect, useRef, useState } from 'react'
import { allPages, api } from './api.js'
import { useResource } from './helpdesk.js'
import { Field, Heading, Notice, Pagination, Resource } from './ui.jsx'

const endpoint = '/admin/knowledge/documents'
const indexLabels = { PENDING: 'Chờ lập chỉ mục', PROCESSING: 'Đang lập chỉ mục', READY: 'Đã sẵn sàng', FAILED: 'Lập chỉ mục lỗi' }
const visibilityLabels = { ALL_AUTHENTICATED: 'Nhân viên và quản trị viên', SUPPORT_ONLY: 'Chỉ quản trị viên' }

export function KnowledgeDocuments() {
  const [page, setPage] = useState(0)
  const [selected, setSelected] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const importKey = useRef(crypto.randomUUID())
  const list = useResource(page, signal => api(`${endpoint}?page=${page}&size=10`, { signal }))

  async function upload(event) {
    event.preventDefault()
    if (busy) return
    const form = event.currentTarget
    const file = form.elements.file.files[0]
    if (!file || !file.name.toLowerCase().endsWith('.docx') || file.size > 10 * 1024 * 1024) {
      setError('Chọn file .docx có dung lượng tối đa 10 MB.')
      return
    }
    const body = new FormData(form)
    body.set('importKey', importKey.current)
    setBusy(true)
    setError('')
    try {
      const { data } = await api(endpoint, { method: 'POST', formData: body })
      setSelected(data.articleId)
      importKey.current = crypto.randomUUID()
      form.reset()
      list.reload()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusy(false)
    }
  }

  return <>
    <Heading eyebrow="Quản trị" title="Kho tri thức RAG" description="Tải tài liệu Word, kiểm tra nội dung và duyệt trước khi cho chatbot sử dụng." />
    <form className="panel stack knowledge-upload" onSubmit={upload}>
      <h2>Tải tài liệu Word</h2>
      <Notice tone="error">{error}</Notice>
      <Field label="File Word .docx, tối đa 10 MB"><input name="file" type="file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required disabled={busy} onChange={() => { importKey.current = crypto.randomUUID(); setError('') }} /></Field>
      <p className="assistant-hint">Sau khi tải, tài liệu được lưu thành bản nháp. Kiểm tra văn bản và bảng đã trích xuất, chọn đối tượng đọc rồi duyệt.</p>
      <div><button className="button primary" disabled={busy}>{busy ? 'Đang đọc tài liệu…' : 'Tải lên và xem trước'}</button></div>
    </form>
    <div className="knowledge-layout">
      <section className="panel stack" aria-label="Danh sách tài liệu">
        <div className="actions"><h2>Tài liệu</h2><button className="button" onClick={list.reload}>Tải lại danh sách</button></div>
        <Resource result={list}>{response => <>
          {!response.data.length && <p>Chưa có tài liệu. Tải file Word đầu tiên để bắt đầu.</p>}
          <div className="knowledge-list">{response.data.map(item => <button key={item.articleId} className={`knowledge-item ${selected === item.articleId ? 'selected' : ''}`} aria-pressed={selected === item.articleId} onClick={() => setSelected(item.articleId)}>
            <strong>{item.title}</strong><span>{item.status === 'DRAFT' ? 'Bản nháp' : indexLabels[item.indexStatus]} · Phiên bản {item.version}</span><small>{visibilityLabels[item.visibility]}</small>
          </button>)}</div>
          <Pagination page={response.page} onPage={setPage} />
        </>}</Resource>
      </section>
      {selected ? <DocumentEditor key={selected} id={selected} onChanged={list.reload} /> : <section className="panel"><h2>Xem trước và duyệt</h2><p>Chọn tài liệu trong danh sách hoặc tải lên một file Word.</p></section>}
    </div>
  </>
}

function DocumentEditor({ id, onChanged }) {
  const result = useResource(id, async signal => {
    const [document, categories] = await Promise.all([api(`${endpoint}/${id}`, { signal }), allPages('/categories', { isActive: true }, signal)])
    return { document: document.data, categories }
  })
  const status = result.data?.document
  useEffect(() => {
    if (status?.status !== 'APPROVED' || !['PENDING', 'PROCESSING'].includes(status.indexStatus)) return
    const timer = setTimeout(result.reload, 4000)
    return () => clearTimeout(timer)
  }, [status, result.reload])
  return <section className="panel knowledge-editor">
    <Resource result={result}>{data => <DocumentReview key={data.document.revision} {...data} onReload={result.reload} onChanged={onChanged} />}</Resource>
  </section>
}

function DocumentReview({ document, categories, onReload, onChanged }) {
  const [fields, setFields] = useState({ title: document.title, content: document.content, visibility: document.visibility, categoryId: document.categoryId || '', keywords: document.keywords.join(', '), os: document.os || '' })
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [preview, setPreview] = useState(true)
  const editable = document.status === 'DRAFT'
  const published = document.publishedVersionId === document.versionId && document.indexStatus === 'READY' && !document.withdrawnAt
  const update = (name, value) => { setFields(previous => ({ ...previous, [name]: value })); setDirty(true) }

  async function execute(action) {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      const options = action === 'save' ? {
        method: 'PATCH', json: { ...fields, categoryId: fields.categoryId ? Number(fields.categoryId) : null, keywords: fields.keywords.split(',').map(word => word.trim()).filter(Boolean), revision: document.revision },
      } : { method: 'POST', json: { revision: document.revision } }
      await api(`${endpoint}/${document.articleId}/${action === 'save' ? 'draft' : 'approve'}`, options)
      onChanged()
      onReload()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusy(false)
    }
  }

  return <div className="stack">
    <div><h2>{editable ? 'Xem trước bản nháp' : 'Nội dung đã duyệt'}</h2><p>{document.sourceFilename || document.code} · Phiên bản {document.version}</p></div>
    <Notice tone="error">{error}</Notice>
    {document.warnings.map((warning, index) => <Notice key={index}>{warning}</Notice>)}
    <Notice>{editable ? 'Bản nháp chưa xuất hiện trong chatbot. Kiểm tra thông tin riêng và nội dung trước khi duyệt.' : published ? 'Tài liệu đã được công bố trong kho tri thức theo quyền đọc đã chọn.' : document.indexStatus === 'FAILED' ? 'Lập chỉ mục chưa thành công. Kiểm tra cấu hình AI hoặc dịch vụ rồi thử lại.' : 'Tài liệu đã duyệt và đang chờ lập chỉ mục. Chế độ AI cần worker queue đang chạy.'}</Notice>
    <Field label="Tiêu đề"><input value={fields.title} maxLength={200} disabled={!editable || busy} onChange={event => update('title', event.target.value)} /></Field>
    <div className="form-grid">
      <Field label="Đối tượng được đọc"><select value={fields.visibility} disabled={!editable || busy} onChange={event => update('visibility', event.target.value)}>{Object.entries(visibilityLabels).map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></Field>
      <Field label="Danh mục"><select value={fields.categoryId} disabled={!editable || busy} onChange={event => update('categoryId', event.target.value)}><option value="">Áp dụng chung</option>{categories.map(category => <option value={category.id} key={category.id}>{category.name}</option>)}</select></Field>
    </div>
    <div className="form-grid">
      <Field label="Từ khóa, cách nhau bằng dấu phẩy"><input value={fields.keywords} disabled={!editable || busy} onChange={event => update('keywords', event.target.value)} placeholder="VPN, tài khoản, mã lỗi…" /></Field>
      <Field label="Hệ điều hành áp dụng"><select value={fields.os} disabled={!editable || busy} onChange={event => update('os', event.target.value)}><option value="">Áp dụng chung</option>{['Windows', 'macOS', 'Linux'].map(os => <option key={os}>{os}</option>)}</select></Field>
    </div>
    <div className="actions"><button className="button" aria-pressed={preview} onClick={() => setPreview(true)}>Xem trước nội dung</button>{editable && <button className="button" aria-pressed={!preview} onClick={() => setPreview(false)}>Chỉnh sửa nội dung</button>}</div>
    {preview ? <div className="document-preview" aria-label="Nội dung trích xuất">{fields.content.split(/\n(?=##\s)/).map((section, index) => {
      const lines = section.split('\n')
      const heading = lines[0].startsWith('## ')
      return <section key={index}>{heading && <h3>{lines[0].slice(3)}</h3>}<p>{heading ? lines.slice(1).join('\n') : section}</p></section>
    })}</div> : <Field label="Nội dung để đưa vào RAG"><textarea value={fields.content} rows={20} maxLength={100000} disabled={busy} onChange={event => update('content', event.target.value)} /></Field>}
    <p className="assistant-hint">Bản xem trước là văn bản trích xuất. Hãy đối chiếu bảng, danh sách và các phần cần bổ sung từ file gốc.</p>
    {dirty && <Notice>Lưu bản nháp để ghi nhận thay đổi trước khi duyệt.</Notice>}
    <div className="actions">
      {editable && <button className="button" disabled={busy || !dirty || !fields.content.trim() || !fields.title.trim()} onClick={() => execute('save')}>Lưu bản nháp</button>}
      {!published && !document.withdrawnAt && <button className="button primary" disabled={busy || dirty || document.indexStatus === 'PROCESSING'} onClick={() => execute('approve')}>{busy ? 'Đang xử lý…' : editable ? 'Duyệt và đưa vào RAG' : 'Thử lại lập chỉ mục'}</button>}
      <button className="button" disabled={busy} onClick={onReload}>Tải lại trạng thái</button>
    </div>
  </div>
}
