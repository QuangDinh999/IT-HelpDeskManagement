import { useEffect, useEffectEvent, useState } from 'react'

export const statusNames = {
  NEW: 'Mới', ASSIGNED: 'Đã phân công', IN_PROGRESS: 'Đang xử lý',
  WAITING_FOR_USER: 'Chờ người dùng', COMPLETED: 'Hoàn tất', CANCELLED: 'Đã hủy',
}
export const priorityNames = { LOW: 'Thấp', MEDIUM: 'Trung bình', HIGH: 'Cao', URGENT: 'Khẩn' }
export const roleNames = { EMPLOYEE: 'Nhân viên', TECHNICIAN: 'Kỹ thuật viên', ADMIN: 'Quản trị viên' }
const dateFormat = new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' })

export function dateTime(value) {
  return value ? dateFormat.format(new Date(value)) : '—'
}

export function hasRole(user, role) {
  return user.roles.some(item => item.name === role)
}

export function canRequestSupport(user) {
  return hasRole(user, 'ADMIN') || !hasRole(user, 'TECHNICIAN')
}

export function avatarInitials(user) {
  const name = user.fullName.normalize('NFC').replace(/\s*\([^()]*\)\s*$/u, '')
  const words = name.match(/\p{L}+/gu)
  const initials = words?.slice(-2).map(word => Array.from(word)[0]).join('')
  return (initials || user.username.slice(0, 2)).toLocaleUpperCase('vi')
}

export function ticketPermissions(user, ticket) {
  const terminal = ['COMPLETED', 'CANCELLED'].includes(ticket.status)
  const early = ['NEW', 'ASSIGNED'].includes(ticket.status)
  const admin = hasRole(user, 'ADMIN')
  const tech = hasRole(user, 'TECHNICIAN')
  const own = String(user.id) === String(ticket.requester.id)
  const assigned = String(user.id) === String(ticket.assignee?.id)
  const support = admin || (tech && assigned)
  return {
    terminal, own, admin, support,
    view: own || support || (tech && !ticket.assignee && ticket.status === 'NEW'),
    edit: !terminal && (admin || (!tech && own && early)),
    assign: !terminal && support,
    claim: tech && !ticket.assignee && ticket.status === 'NEW',
    cancel: !terminal && (admin || (own && early)),
    comment: !terminal && (support || own),
  }
}

export function useResource(key, loader) {
  const load = useEffectEvent(loader)
  const [version, setVersion] = useState(0)
  const [state, setState] = useState(null)
  useEffect(() => {
    const controller = new AbortController()
    async function fetchData() {
      try {
        const data = await load(controller.signal)
        if (!controller.signal.aborted) setState({ key, version, data })
      } catch (error) {
        if (!controller.signal.aborted) setState({ key, version, error })
      }
    }
    void fetchData()
    return () => controller.abort()
  }, [key, version])
  const current = state?.key === key && state.version === version ? state : null
  return { ...current, loading: !current, reload: () => setVersion(value => value + 1) }
}
