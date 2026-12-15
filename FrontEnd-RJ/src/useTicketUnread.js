import { useEffect, useState } from 'react'
import { api, queryPath } from './api.js'
import { ticketCommentReadState } from './commentReadState.js'

export function useTicketUnread(rows, userId) {
  const ticketIds = rows.map(ticket => String(ticket.id)).join(',')
  const key = `${userId}:${ticketIds}`
  const [state, setState] = useState(null)
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    if (!ticketIds) return
    const ids = ticketIds.split(',')
    const receipts = new Map(ids.map(id => [id, ticketCommentReadState(userId, `/tickets/${id}`)]))
    const controller = new AbortController()
    let timer
    let running = false
    let stopped = false
    async function update() {
      if (running || stopped) return
      running = true
      const cursors = Object.fromEntries(ids.map(id => [id, receipts.get(id).cursor]))
      const query = Object.fromEntries(ids.map(id => [`readAfter[${id}]`, cursors[id]]))
      try {
        const { data } = await api(queryPath('/tickets/comment-updates', query), { signal: controller.signal })
        if (!controller.signal.aborted) {
          const counts = Object.fromEntries(data.filter(item => receipts.get(String(item.ticketId))?.cursor === cursors[item.ticketId])
            .map(item => [item.ticketId, item.unreadCount]))
          setState({ key, counts })
        }
      } catch (error) {
        if (!controller.signal.aborted) {
          stopped = [401, 403, 404].includes(error.status)
          setState(current => ({ key, counts: !stopped && current?.key === key ? current.counts : {}, error }))
        }
      } finally {
        running = false
        if (!stopped && !controller.signal.aborted) timer = setTimeout(() => void update(), document.hidden ? 15000 : 4000)
      }
    }
    const wake = () => {
      if (document.hidden || running || stopped) return
      clearTimeout(timer)
      void update()
    }
    void update()
    window.addEventListener('focus', wake)
    window.addEventListener('online', wake)
    document.addEventListener('visibilitychange', wake)
    return () => {
      controller.abort()
      clearTimeout(timer)
      window.removeEventListener('focus', wake)
      window.removeEventListener('online', wake)
      document.removeEventListener('visibilitychange', wake)
    }
  }, [ticketIds, userId, key, attempt])
  return { counts: state?.key === key ? state.counts : {}, error: state?.key === key ? state.error : null, retry: () => setAttempt(value => value + 1) }
}
