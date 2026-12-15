import { useEffect, useRef, useState } from 'react'
import { api } from './api.js'
import { useResource } from './helpdesk.js'
import { Dialog, Field, Heading, Notice, Resource } from './ui.jsx'

const examples = ['VPN báo lỗi 809 trên Windows 11', 'Wi-Fi kết nối nhưng không vào được Internet', 'Outlook không nhận được thư mới', 'Máy in báo kẹt giấy']

export function Assistant({ chat, setChat, onTicket }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [source, setSource] = useState(null)
  const active = useRef(null)
  const end = useRef(null)
  useEffect(() => () => active.current?.abort(), [])
  useEffect(() => { end.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }) }, [chat.messages.length, busy])

  async function ask(event) {
    event.preventDefault()
    if (active.current || !chat.input.trim()) return
    const controller = new AbortController()
    active.current = controller
    setBusy(true)
    setError('')
    const input = chat.input.trim()
    const question = chat.pendingQuestion || input
    const clarification = chat.pendingQuestion ? input : undefined
    try {
      const { data } = await api('/assistant/answers', { method: 'POST', json: { question, clarification }, signal: controller.signal })
      if (controller.signal.aborted) return
      setChat(previous => ({
        input: '', pendingQuestion: data.outcome === 'needs_clarification' ? question : null,
        messages: [...previous.messages, { question: input, answer: data }],
      }))
    } catch (failure) {
      if (!controller.signal.aborted) setError(failure.message)
    } finally {
      if (active.current === controller) {
        active.current = null
        setBusy(false)
      }
    }
  }

  function ticket(draft) {
    const description = draft?.description || [chat.pendingQuestion, chat.input].filter(Boolean).join('\n')
    onTicket(draft || { title: description.slice(0, 200), description })
  }

  return (
    <>
      <Heading eyebrow="Hỗ trợ người dùng" title="Trợ lý IT" description="Tìm hướng dẫn, kiểm tra nguồn và chuyển sự cố tới kỹ thuật viên khi cần.">
        <button className="button" onClick={() => ticket()}>Tạo yêu cầu hỗ trợ</button>
      </Heading>
      <div className="assistant-layout">
        <section className="panel assistant-chat" aria-label="Hội thoại với Trợ lý IT">
          {!chat.messages.length && <div className="assistant-welcome"><h2>Bạn đang gặp sự cố gì?</h2><p>Mô tả thiết bị, ứng dụng và mã lỗi nếu có.</p><div className="assistant-examples">{examples.map(example => <button key={example} className="button" disabled={busy} onClick={() => setChat(previous => ({ ...previous, input: example }))}>{example}</button>)}</div></div>}
          <div className="assistant-messages" aria-live="polite" aria-busy={busy}>
            {chat.messages.map((message, index) => <div className="assistant-turn" key={index}>
              <div className="assistant-question"><strong>Bạn</strong><p>{message.question}</p></div>
              <article className="assistant-answer">
                <strong>Trợ lý IT</strong>
                {message.answer.mode === 'search' && <p className="assistant-mode">Nội dung được trích từ tài liệu đã duyệt.</p>}
                {message.answer.parts.map((part, partIndex) => <div className="assistant-part" key={partIndex}><p>{part.text}</p><div className="actions">{part.sourceIds.map(id => {
                  const reference = message.answer.sources.find(item => item.id === id)
                  return reference && <button className="source-link" key={id} onClick={() => setSource(reference)}>Nguồn {id} · {reference.sectionTitle || reference.title}</button>
                })}</div></div>)}
                <button className="button" onClick={() => ticket(message.answer.ticketDraft)}>Chuyển sang tạo ticket</button>
              </article>
            </div>)}
            {busy && <p className="load-state" role="status">Đang tìm hướng dẫn và kiểm tra nguồn…</p>}
            <div ref={end} />
          </div>
          <form className="stack assistant-composer" onSubmit={ask}>
            <Notice tone="error">{error}</Notice>
            {chat.pendingQuestion && <Notice>Nhập thông tin bổ sung cho câu hỏi trước, hoặc chọn “Hỏi vấn đề mới”.</Notice>}
            <Field label={chat.pendingQuestion ? 'Thông tin bổ sung' : 'Câu hỏi của bạn'}><textarea value={chat.input} onChange={event => setChat(previous => ({ ...previous, input: event.target.value }))} rows={3} maxLength={chat.pendingQuestion ? 1000 : 2000} required disabled={busy} placeholder="Ví dụ VPN báo lỗi 809 trên Windows 11…" /></Field>
            <p className="assistant-hint">Giữ mật khẩu, OTP và token riêng. Các bài mẫu cần được đội IT xác nhận trước khi áp dụng tại doanh nghiệp.</p>
            <div className="actions"><button className="button primary" disabled={busy || !chat.input.trim()}>{busy ? 'Đang tìm…' : 'Gửi câu hỏi'}</button><button type="button" className="button" disabled={busy} onClick={() => { setChat({ messages: [], pendingQuestion: null, input: '' }); setError('') }}>Hỏi vấn đề mới</button></div>
          </form>
        </section>
        <aside className="panel assistant-about"><h2>Cách sử dụng</h2><p>Nêu rõ triệu chứng và các bước bạn đã thử.</p><p>Mở nguồn bên dưới câu trả lời để xem hướng dẫn và điều kiện áp dụng.</p><p>Nếu vẫn gặp lỗi, chuyển sang ticket và kiểm tra mô tả trước khi gửi.</p></aside>
      </div>
      {source && <KnowledgeSource source={source} onClose={() => setSource(null)} />}
    </>
  )
}

function KnowledgeSource({ source, onClose }) {
  const result = useResource(`${source.articleId}-${source.version}`, async signal => (await api(`/knowledge/articles/${source.articleId}?version=${source.version}`, { signal })).data)
  return <Dialog title="Nguồn hướng dẫn" onClose={onClose}>
    <Resource result={result}>{article => <div className="stack knowledge-source"><h3>{article.title}</h3><p>Phiên bản {article.version}</p>{article.sections.map((section, index) => <section key={index} className={section.sectionId === source.sectionId ? 'source-highlight' : ''}><h4>{section.title}</h4><p>{section.content}</p></section>)}</div>}</Resource>
  </Dialog>
}
