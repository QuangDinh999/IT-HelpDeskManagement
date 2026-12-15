const apiBase = (import.meta.env?.VITE_API_BASE_URL || '/api/v1').replace(/\/+$/, '')
const storageKey = `helpdesk.session.v1:${apiBase}`

export class ApiError extends Error {
  constructor(status, payload) {
    super(payload?.message || (status >= 500
      ? 'Máy chủ chưa thể xử lý yêu cầu. Vui lòng thử lại.'
      : 'Phản hồi từ máy chủ không hợp lệ.'))
    this.status = status
    this.code = payload?.code
    this.fields = Object.fromEntries(
      Array.isArray(payload?.errors)
        ? payload.errors.filter(item => item?.field).map(item => [item.field, item.message])
        : Object.entries(payload?.errors || {}).map(([field, message]) => [field, [].concat(message).join(' ')]),
    )
  }
}

export function queryPath(path, params) {
  const query = new URLSearchParams()
  for (const [name, value] of Object.entries(params || {})) {
    if (value !== '' && value != null) query.set(name, value)
  }
  return query.size ? `${path}?${query}` : path
}

async function send(path, { method = 'GET', json, formData, signal, token } = {}) {
  const headers = { Accept: 'application/json' }
  if (json !== undefined) headers['Content-Type'] = 'application/json'
  if (token) headers.Authorization = `Bearer ${token}`

  let response
  try {
    response = await fetch(`${apiBase}${path}`, {
      method, headers, body: formData ?? JSON.stringify(json), signal,
    })
  } catch (error) {
    if (error.name === 'AbortError') throw error
    throw new Error('Không kết nối được API. Kiểm tra kết nối và máy chủ Laravel.')
  }
  if (response.status === 204) return null
  const payload = await response.json().catch(() => null)
  if (!response.ok || !payload || !Object.hasOwn(payload, 'data')) {
    throw new ApiError(response.status, payload)
  }
  return payload
}

let session = null
let refreshTask = null
let restoreTask = null
let authRevision = 0
let closingSession = null
const subscribers = new Set()

function storeTokens(value) {
  try {
    if (value) {
      sessionStorage.setItem(storageKey, JSON.stringify({ accessToken: value.accessToken, refreshToken: value.refreshToken }))
    } else {
      sessionStorage.removeItem(storageKey)
    }
  } catch {
    // Sign-in still works in memory when browser storage is unavailable.
  }
}

function storedTokens() {
  try {
    const saved = sessionStorage.getItem(storageKey)
    if (!saved) return null
    const tokens = JSON.parse(saved)
    if (tokens && ['accessToken', 'refreshToken'].every(name => typeof tokens[name] === 'string' && tokens[name].length > 0 && tokens[name].length <= 4096)) {
      return { accessToken: tokens.accessToken, refreshToken: tokens.refreshToken }
    }
  } catch {
    // Ignore corrupt data and browsers that deny access to sessionStorage.
  }
  storeTokens(null)
  return null
}

function setSession(value) {
  if (!value || value.identity !== closingSession) storeTokens(value)
  session = value
  for (const listener of subscribers) listener()
}

export function getSession() {
  return session
}

export function subscribeSession(listener) {
  subscribers.add(listener)
  return () => subscribers.delete(listener)
}

export async function signIn(login, password) {
  const revision = ++authRevision
  const { data } = await send('/auth/login', { method: 'POST', json: { login, password } })
  if (revision !== authRevision) throw new ApiError(401, { message: 'Phiên đăng nhập đã thay đổi. Vui lòng thử lại.' })
  setSession({ ...data, identity: Symbol('session') })
}

export function clearSession() {
  authRevision += 1
  setSession(null)
}

export function restoreSession() {
  if (session) return Promise.resolve()
  if (restoreTask) return restoreTask
  const tokens = storedTokens()
  if (!tokens) return Promise.resolve()
  const revision = authRevision
  restoreTask = (async () => {
    let restored
    try {
      const { data: user } = await send('/auth/me', { token: tokens.accessToken })
      restored = { ...tokens, user }
    } catch (error) {
      if (error.status !== 401 || revision !== authRevision) throw error
      const { data } = await send('/auth/refresh', { method: 'POST', json: { refreshToken: tokens.refreshToken } })
      restored = data
    }
    if (revision === authRevision) setSession({ ...restored, identity: Symbol('session') })
  })().catch(error => {
    if (revision !== authRevision) return
    if ([401, 403].includes(error.status)) {
      clearSession()
      return
    }
    // A temporary outage keeps the stored tokens available for an explicit retry.
    throw error
  }).finally(() => { restoreTask = null })
  return restoreTask
}

function refresh(stale) {
  if (session?.identity !== stale.identity) return Promise.reject(new ApiError(401))
  if (session.accessToken !== stale.accessToken) return Promise.resolve(session)
  if (refreshTask?.identity === stale.identity) return refreshTask.promise
  const task = { identity: stale.identity }
  task.promise = send('/auth/refresh', {
    method: 'POST', json: { refreshToken: stale.refreshToken },
  }).then(({ data }) => {
    if (session?.identity !== stale.identity) throw new ApiError(401)
    const current = { ...stale, ...data }
    setSession(current)
    return current
  }).catch(error => {
    if ([401, 403].includes(error.status) && session?.identity === stale.identity) clearSession()
    throw error
  }).finally(() => {
    if (refreshTask === task) refreshTask = null
  })
  refreshTask = task
  return task.promise
}

export async function api(path, options = {}) {
  const current = session
  if (!current) throw new ApiError(401, { message: 'Vui lòng đăng nhập lại.' })
  function request(auth) {
    const json = typeof options.json === 'function' ? options.json(auth) : options.json
    return send(path, { ...options, json, token: auth.accessToken })
  }
  try {
    return await request(current)
  } catch (error) {
    if (error.code === 'ACCOUNT_DISABLED' && session?.identity === current.identity) clearSession()
    if (error.status !== 401 || options.signal?.aborted) throw error
    return request(await refresh(current))
  }
}

export async function signOut() {
  const current = session
  if (!current) {
    clearSession()
    return
  }
  authRevision += 1
  closingSession = current.identity
  storeTokens(null)
  try {
    await api('/auth/logout', {
      method: 'POST', json: auth => ({ refreshToken: auth.refreshToken }),
    })
  } finally {
    if (session?.identity === current.identity) clearSession()
    if (closingSession === current.identity) closingSession = null
  }
}

export async function allPages(path, params, signal) {
  const rows = []
  let page = 0
  let totalPages
  do {
    const response = await api(queryPath(path, { ...params, page, size: 100 }), { signal })
    rows.push(...response.data)
    totalPages = response.page.totalPages
    page += 1
  } while (page < totalPages)
  return rows
}
