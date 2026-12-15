import assert from 'node:assert/strict'
import { test } from 'node:test'
import { ApiError, queryPath } from './api.js'

test('query parameters omit blank values but preserve zero and false', () => {
  const path = queryPath('/tickets', { page: 0, active: false, status: 'NEW', empty: '', missing: undefined, unset: null })
  assert.equal(path, '/tickets?page=0&active=false&status=NEW')
  assert.equal(queryPath('/tickets'), '/tickets')
  assert.equal(queryPath('/tickets', { empty: '' }), '/tickets')
})

test('search text is encoded as one parameter and round-trips Vietnamese and special characters', () => {
  const search = 'Mạng nội bộ & VPN? page=99 #lỗi'
  const path = queryPath('/tickets', { search, page: 0 })
  const params = new URL(path, 'https://helpdesk.test').searchParams
  assert.equal(params.get('search'), search)
  assert.equal(params.get('page'), '0')
  assert.equal(params.size, 2)
})

test('API validation errors support the application error list and Laravel field dictionaries', () => {
  const listed = new ApiError(422, { code: 'VALIDATION_ERROR', message: 'Dữ liệu không hợp lệ.', errors: [
    { field: 'title', message: 'Cần tiêu đề.' }, null, { message: 'General error' },
  ] })
  assert.equal(listed.status, 422)
  assert.equal(listed.code, 'VALIDATION_ERROR')
  assert.equal(listed.message, 'Dữ liệu không hợp lệ.')
  assert.deepEqual(listed.fields, { title: 'Cần tiêu đề.' })
  assert.deepEqual(new ApiError(422, { errors: { title: ['Required.', 'Too short.'], description: 'Required.' } }).fields,
    { title: 'Required. Too short.', description: 'Required.' })
})

test('missing API error bodies provide a usable message and no invalid form fields', () => {
  for (const status of [401, 403, 500, 503]) {
    const error = new ApiError(status, null)
    assert.ok(error instanceof Error)
    assert.ok(error.message.length > 0)
    assert.deepEqual(error.fields, {})
  }
})
