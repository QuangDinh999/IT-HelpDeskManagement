import assert from 'node:assert/strict'
import { test } from 'node:test'
import { commentReadState, ticketCommentReadState } from './commentReadState.js'

function memoryStorage() {
  const items = new Map()
  return { getItem: key => items.get(key) ?? null, setItem: (key, value) => items.set(key, value) }
}

test('TC-COM-03 read receipts survive reload and stay separate for each account and ticket', () => {
  const storage = memoryStorage()
  const receipt = commentReadState(2, '/tickets/4', storage)
  assert.equal(receipt.cursor, '0')
  assert.equal(receipt.markRead('12'), true)
  assert.equal(commentReadState(2, '/tickets/4', storage).cursor, '12')
  assert.equal(commentReadState(3, '/tickets/4', storage).cursor, '0')
  assert.equal(commentReadState(2, '/tickets/5', storage).cursor, '0')
  assert.equal(commentReadState(2, '/tickets/4', memoryStorage()).cursor, '0')
})

test('old responses cannot move the cursor backwards and large IDs remain exact', () => {
  const receipt = commentReadState(2, '/tickets/4', memoryStorage())
  assert.equal(receipt.markRead('9007199254740993'), true)
  assert.equal(receipt.markRead('9007199254740992'), false)
  assert.equal(receipt.markRead('9007199254740993'), false)
  assert.equal(receipt.markRead('9007199254740994'), true)
  assert.equal(receipt.cursor, '9007199254740994')
})

test('corrupt or blocked storage cannot break reading comments', () => {
  for (const value of ['-1', '01', 'abc', '[object Object]', '9999999999999999999']) {
    const receipt = commentReadState(2, '/tickets/4', { getItem: () => value })
    assert.equal(receipt.cursor, '0')
    assert.equal(receipt.markRead(value), false)
  }
  const blocked = { getItem() { throw Error('blocked') }, setItem() { throw Error('blocked') } }
  const receipt = commentReadState(2, '/tickets/4', blocked)
  assert.equal(receipt.markRead('20'), true)
  assert.equal(receipt.cursor, '20')
})

test('TC-COM-02 and TC-COM-03 opening a list preserves the cursor and list and detail share later reads', () => {
  const listBeforeReading = ticketCommentReadState('shared-test-user', '/tickets/4')
  assert.equal(listBeforeReading.cursor, '0')
  const detail = ticketCommentReadState('shared-test-user', '/tickets/4')
  detail.markRead('42')
  const list = ticketCommentReadState('shared-test-user', '/tickets/4')
  assert.equal(list.cursor, '42')
  assert.equal(list, detail)
  assert.equal(listBeforeReading.cursor, '42')
  assert.equal(ticketCommentReadState('another-test-user', '/tickets/4').cursor, '0')
  assert.equal(ticketCommentReadState('shared-test-user', '/tickets/5').cursor, '0')
})
