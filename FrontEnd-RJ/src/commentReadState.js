export function commentReadState(userId, ticketPath, storage) {
  const key = `helpdesk.comments.read.v1:${userId}:${ticketPath}`
  let cursor = '0'
  try {
    const saved = storage?.getItem(key)
    if (/^(0|[1-9][0-9]{0,17})$/.test(saved || '')) cursor = saved
  } catch { /* The in-memory receipt still works when storage is blocked. */ }
  return {
    get cursor() { return cursor },
    markRead(id) {
      const value = String(id)
      if (!/^(0|[1-9][0-9]{0,17})$/.test(value) || BigInt(value) <= BigInt(cursor)) return false
      cursor = value
      try { storage?.setItem(key, cursor) } catch { /* Keep the in-memory receipt. */ }
      return true
    },
  }
}

// Share the receipt across list/detail navigation, including when storage is blocked.
const tabReceipts = new Map()
export function ticketCommentReadState(userId, ticketPath) {
  const key = `${userId}:${ticketPath}`
  if (!tabReceipts.has(key)) {
    let storage
    try { storage = sessionStorage } catch { /* Use the shared in-memory receipt. */ }
    tabReceipts.set(key, commentReadState(userId, ticketPath, storage))
  }
  return tabReceipts.get(key)
}
