import assert from 'node:assert/strict'
import { test } from 'node:test'

let moduleId = 0
const key = 'helpdesk.session.v1:/api/v1'
const user = { id: 1, username: 'employee', roles: [{ name: 'EMPLOYEE' }] }
const tokens = (suffix = 'old', account = user) => ({ accessToken: `access-${suffix}`, refreshToken: `refresh-${suffix}`, user: account, tokenType: 'Bearer', expiresIn: 900 })
const response = (data, status = 200) => new Response(JSON.stringify(status >= 400 ? data : { data }), { status })
const loadApi = () => import(`./api.js?test=${moduleId++}`)

function environment(t, handler) {
  const values = new Map()
  const calls = []
  const storageDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'sessionStorage')
  const previousFetch = globalThis.fetch
  Object.defineProperty(globalThis, 'sessionStorage', { configurable: true, value: {
    getItem: name => values.get(name) ?? null,
    setItem: (name, value) => values.set(name, value),
    removeItem: name => values.delete(name),
  } })
  globalThis.fetch = async (url, options) => {
    const request = { url, options, body: options.body && typeof options.body === 'string' ? JSON.parse(options.body) : options.body }
    calls.push(request)
    return handler(request)
  }
  t.after(() => {
    globalThis.fetch = previousFetch
    if (storageDescriptor) Object.defineProperty(globalThis, 'sessionStorage', storageDescriptor)
    else delete globalThis.sessionStorage
  })
  return { values, calls }
}

test('TC-AUT-04 reload verifies the user with Laravel and restores the current roles', async t => {
  const currentUser = { ...user, fullName: 'Updated profile', roles: [{ name: 'TECHNICIAN' }] }
  const { values, calls } = environment(t, ({ url }) => response(url.endsWith('/login') ? tokens() : currentUser))
  const firstPage = await loadApi()
  await firstPage.signIn('employee', 'password-for-test')
  assert.deepEqual(JSON.parse(values.get(key)), { accessToken: 'access-old', refreshToken: 'refresh-old' })
  assert.ok(!values.get(key).includes('password-for-test'))
  const reloaded = await loadApi()
  assert.equal(reloaded.getSession(), null)
  await reloaded.restoreSession()
  assert.deepEqual(reloaded.getSession().user, currentUser)
  assert.equal(calls.filter(call => call.url.endsWith('/me')).length, 1)
  assert.equal(calls.filter(call => call.url.endsWith('/refresh')).length, 0)
})

test('TC-AUT-05 an expired access token is refreshed only once during concurrent startup', async t => {
  const { values, calls } = environment(t, ({ url, body }) => {
    if (url.endsWith('/me')) return response({ code: 'UNAUTHENTICATED' }, 401)
    assert.equal(body.refreshToken, 'refresh-old')
    return response(tokens('new'))
  })
  values.set(key, JSON.stringify(tokens()))
  const api = await loadApi()
  await Promise.all([api.restoreSession(), api.restoreSession(), api.restoreSession()])
  assert.equal(calls.filter(call => call.url.endsWith('/refresh')).length, 1)
  assert.equal(api.getSession().accessToken, 'access-new')
  assert.equal(JSON.parse(values.get(key)).refreshToken, 'refresh-new')
})

test('concurrent protected requests share refresh and persist the rotated pair', async t => {
  const { calls, values } = environment(t, ({ url, options }) => {
    if (url.endsWith('/login')) return response(tokens())
    if (url.endsWith('/refresh')) return response(tokens('new'))
    if (options.headers.Authorization === 'Bearer access-old') return response({ code: 'UNAUTHENTICATED' }, 401)
    return response({ ok: true })
  })
  const api = await loadApi()
  await api.signIn('employee', 'password-for-test')
  const results = await Promise.all(['/tickets', '/categories', '/auth/me'].map(path => api.api(path)))
  assert.ok(results.every(item => item.data.ok))
  assert.equal(calls.filter(call => call.url.endsWith('/refresh')).length, 1)
  assert.equal(JSON.parse(values.get(key)).refreshToken, 'refresh-new')
})

test('TC-ADM-03 revoked refresh tokens and disabled accounts clear stored credentials', async t => {
  let disabled = false
  const { values } = environment(t, ({ url }) => {
    if (disabled) return response({ code: 'ACCOUNT_DISABLED' }, 403)
    return response({ code: url.endsWith('/me') ? 'UNAUTHENTICATED' : 'INVALID_REFRESH_TOKEN' }, 401)
  })
  values.set(key, JSON.stringify(tokens()))
  const expired = await loadApi()
  await expired.restoreSession()
  assert.equal(expired.getSession(), null)
  assert.equal(values.has(key), false)
  disabled = true
  values.set(key, JSON.stringify(tokens()))
  const blocked = await loadApi()
  await blocked.restoreSession()
  assert.equal(blocked.getSession(), null)
  assert.equal(values.has(key), false)
})

test('TC-UI-02 temporary outages preserve credentials for retry', async t => {
  let offline = true
  const { values } = environment(t, () => {
    if (offline) throw new TypeError('network unavailable')
    return response(user)
  })
  values.set(key, JSON.stringify(tokens()))
  const api = await loadApi()
  await assert.rejects(api.restoreSession(), /Không kết nối được API/)
  assert.equal(values.has(key), true)
  assert.equal(api.getSession(), null)
  offline = false
  await api.restoreSession()
  assert.equal(api.getSession().user.id, user.id)
})

test('TC-AUT-06 logout removes storage immediately and refresh during logout cannot restore it', async t => {
  let finishLogout
  const { values, calls } = environment(t, ({ url, options }) => {
    if (url.endsWith('/login')) return response(tokens())
    if (url.endsWith('/refresh')) return response(tokens('new'))
    if (url.endsWith('/logout') && options.headers.Authorization === 'Bearer access-old') return response({ code: 'UNAUTHENTICATED' }, 401)
    return new Promise(resolve => { finishLogout = () => resolve(response({ message: 'Logged out' })) })
  })
  const api = await loadApi()
  await api.signIn('employee', 'password-for-test')
  const logout = api.signOut()
  assert.equal(values.has(key), false)
  for (let i = 0; i < 20 && !finishLogout; i++) await new Promise(resolve => setImmediate(resolve))
  assert.equal(typeof finishLogout, 'function')
  assert.equal(values.has(key), false)
  assert.equal(calls.filter(call => call.url.endsWith('/refresh')).length, 1)
  finishLogout()
  await logout
  assert.equal(api.getSession(), null)
  const reloaded = await loadApi()
  await reloaded.restoreSession()
  assert.equal(reloaded.getSession(), null)
})

test('a late startup response cannot resurrect a cleared session', async t => {
  let finish
  const { values } = environment(t, () => new Promise(resolve => { finish = () => resolve(response(user)) }))
  values.set(key, JSON.stringify(tokens()))
  const api = await loadApi()
  const restoring = api.restoreSession()
  api.clearSession()
  finish()
  await restoring
  assert.equal(api.getSession(), null)
  assert.equal(values.has(key), false)
})

test('a failed logout clears credentials and an old logout cannot clear a new login', async t => {
  let finishLogout
  const { values } = environment(t, ({ url, body }) => {
    if (url.endsWith('/login')) return response(tokens(body.login))
    return new Promise(resolve => { finishLogout = () => resolve(response({}, 503)) })
  })
  const api = await loadApi()
  await api.signIn('first', 'password-for-test')
  const logout = api.signOut()
  await api.signIn('second', 'password-for-test')
  finishLogout()
  await assert.rejects(logout)
  assert.equal(api.getSession().accessToken, 'access-second')
  assert.equal(JSON.parse(values.get(key)).refreshToken, 'refresh-second')
})

test('malformed storage is discarded and disabled browser storage keeps sign-in usable', async t => {
  const { values, calls } = environment(t, () => response(tokens()))
  values.set(key, '{invalid-json')
  const api = await loadApi()
  await api.restoreSession()
  assert.equal(values.has(key), false)
  assert.equal(calls.length, 0)
  Object.defineProperty(globalThis, 'sessionStorage', { configurable: true, get() { throw new Error('Storage denied') } })
  await api.signIn('employee', 'password-for-test')
  assert.equal(api.getSession().user.id, user.id)
  api.clearSession()
  assert.equal(api.getSession(), null)
})

test('allPages combines zero-based pages and forwards filters and cancellation signal', async t => {
  const controller = new AbortController()
  const { calls } = environment(t, ({ url, options }) => {
    if (url.endsWith('/login')) return response(tokens())
    const query = new URL(url, 'https://helpdesk.test').searchParams
    const page = Number(query.get('page'))
    assert.equal(query.get('status'), 'ASSIGNED')
    assert.equal(query.get('size'), '100')
    assert.equal(options.signal, controller.signal)
    return new Response(JSON.stringify({ data: [{ id: page + 1 }], page: { totalPages: 3 } }))
  })
  const api = await loadApi()
  await api.signIn('employee', 'password-for-test')
  assert.deepEqual(await api.allPages('/tickets', { status: 'ASSIGNED' }, controller.signal), [{ id: 1 }, { id: 2 }, { id: 3 }])
  assert.equal(calls.filter(call => call.url.includes('/tickets?')).length, 3)
})

test('an empty paginated list stops after the initial request', async t => {
  const { calls } = environment(t, ({ url }) => url.endsWith('/login')
    ? response(tokens())
    : new Response(JSON.stringify({ data: [], page: { totalPages: 0 } })))
  const api = await loadApi()
  await api.signIn('employee', 'password-for-test')
  assert.deepEqual(await api.allPages('/users'), [])
  assert.equal(calls.length, 2)
})

test('aborted protected requests preserve the session and do not refresh tokens', async t => {
  const controller = new AbortController()
  const aborted = new DOMException('Cancelled by user', 'AbortError')
  const { calls } = environment(t, ({ url }) => {
    if (url.endsWith('/login')) return response(tokens())
    controller.abort()
    throw aborted
  })
  const api = await loadApi()
  await api.signIn('employee', 'password-for-test')
  await assert.rejects(api.api('/tickets', { signal: controller.signal }), error => error === aborted)
  assert.equal(api.getSession().accessToken, 'access-old')
  assert.equal(calls.filter(call => call.url.endsWith('/refresh')).length, 0)
})
