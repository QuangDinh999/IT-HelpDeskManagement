import { useEffect, useEffectEvent, useState } from 'react'
import { api, queryPath } from './api.js'
import { ticketCommentReadState } from './commentReadState.js'

export function useLiveComments({ base, userId, page, revision, enabled, onSnapshot, onUnread }) {
  const [state, setState] = useState(null)
  const [retry, setRetry] = useState(0)
  const [connectionError, setConnectionError] = useState('')
  const [receipts] = useState(() => ticketCommentReadState(userId, base))
  const accept = useEffectEvent((payload, requestedPage, cursor) => {
    if (onSnapshot(payload.sync) === false) return
    if (cursor === receipts.cursor) onUnread(payload.sync.unreadCount)
    setConnectionError('')
    setState(current => {
      if (requestedPage !== page) {
        if (current?.response && !payload.sync.canReadInternal) {
          return { ...current, response: { ...current.response, data: current.response.data.filter(comment => !comment.isInternal) } }
        }
        return current
      }
      const response = { data: payload.data, page: payload.page, sync: payload.sync }
      if (current?.page === page && JSON.stringify(current.response) === JSON.stringify(response)) return current
      return { page, response }
    })
  })
  const failed = useEffectEvent(error => {
    setConnectionError(error.message)
    if ([401, 403, 404].includes(error.status)) {
      setState({ page, error })
      onUnread(0)
    } else {
      setState(current => current?.page === page && current.response ? current : { page, error })
    }
  })
  useEffect(() => {
    if (!enabled) return
    const controller = new AbortController()
    let timer
    let running = false
    let stopped = false
    async function fetchComments(requestedPage) {
      if (running || stopped) return
      running = true
      const cursor = receipts.cursor
      try {
        const response = await api(queryPath(`${base}/comments`, { page: requestedPage, size: 8, sort: 'id,desc', readAfterId: cursor }), { signal: controller.signal })
        if (!controller.signal.aborted) accept(response, requestedPage, cursor)
      } catch (error) {
        if (!controller.signal.aborted) {
          failed(error)
          stopped = [401, 403, 404].includes(error.status)
        }
      } finally {
        running = false
        if (!stopped && !controller.signal.aborted) timer = setTimeout(() => void fetchComments(0), document.hidden ? 15000 : 4000)
      }
    }
    const wake = () => {
      if (document.hidden || running || stopped) return
      clearTimeout(timer)
      void fetchComments(0)
    }
    void fetchComments(page)
    window.addEventListener('focus', wake)
    document.addEventListener('visibilitychange', wake)
    window.addEventListener('online', wake)
    return () => {
      controller.abort()
      clearTimeout(timer)
      window.removeEventListener('focus', wake)
      document.removeEventListener('visibilitychange', wake)
      window.removeEventListener('online', wake)
    }
  }, [base, page, revision, retry, enabled, receipts])

  const markRead = id => {
    if (!receipts.markRead(id)) return
    onUnread(0)
    setRetry(value => value + 1)
  }
  const current = state?.page === page ? state : null
  return { response: current?.response, error: current?.error, loading: !current, connectionError, markRead, reload: () => setRetry(value => value + 1) }
}

export function useVisibleCommentsRead(marker, latestId, active, markRead) {
  const readVisible = useEffectEvent(() => {
    if (active && !document.hidden && document.hasFocus()) markRead(latestId)
  })
  useEffect(() => {
    if (!active || !marker.current) return
    let visible = false
    const acknowledge = () => { if (visible) readVisible() }
    const observer = new IntersectionObserver(entries => {
      visible = entries[0]?.isIntersecting === true
      acknowledge()
    }, { threshold: 1 })
    observer.observe(marker.current)
    window.addEventListener('focus', acknowledge)
    document.addEventListener('visibilitychange', acknowledge)
    return () => {
      observer.disconnect()
      window.removeEventListener('focus', acknowledge)
      document.removeEventListener('visibilitychange', acknowledge)
    }
  }, [marker, latestId, active])
}
