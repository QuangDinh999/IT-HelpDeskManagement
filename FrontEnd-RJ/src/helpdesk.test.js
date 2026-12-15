import assert from 'node:assert/strict'
import { test } from 'node:test'
import { avatarInitials, canRequestSupport, ticketPermissions } from './helpdesk.js'

const account = (id, ...roles) => ({ id, roles: roles.map(name => ({ name })) })
const ticket = { status: 'ASSIGNED', requester: { id: 1 }, assignee: { id: 2 } }

test('technicians cannot edit fields but can hand off, change state and comment on assigned tickets', () => {
  const access = ticketPermissions(account(2, 'TECHNICIAN'), ticket)
  assert.equal(access.edit, false)
  assert.equal(access.assign, true)
  assert.equal(access.support, true)
  assert.equal(access.comment, true)
  const handedOff = ticketPermissions(account(2, 'TECHNICIAN'), { ...ticket, assignee: { id: 3 } })
  assert.equal(handedOff.edit, false)
  assert.equal(handedOff.view, false)
  assert.equal(handedOff.assign, false)
  assert.equal(handedOff.support, false)
  assert.equal(handedOff.comment, false)
})

test('technician requester cannot bypass editing restriction and admin role retains editing', () => {
  assert.equal(ticketPermissions(account(1, 'TECHNICIAN', 'EMPLOYEE'), ticket).edit, false)
  assert.equal(ticketPermissions(account(1, 'EMPLOYEE'), ticket).edit, true)
  assert.equal(ticketPermissions(account(1, 'EMPLOYEE'), { ...ticket, status: 'IN_PROGRESS' }).edit, false)
  assert.equal(ticketPermissions(account(2, 'ADMIN', 'TECHNICIAN'), ticket).edit, true)
  assert.equal(ticketPermissions(account(2, 'ADMIN'), { ...ticket, status: 'COMPLETED' }).edit, false)
})

test('technician cannot create tickets or use the chatbot, including with an employee role', () => {
  assert.equal(canRequestSupport(account(2, 'TECHNICIAN')), false)
  assert.equal(canRequestSupport(account(2, 'TECHNICIAN', 'EMPLOYEE')), false)
  assert.equal(canRequestSupport(account(1, 'EMPLOYEE')), true)
  assert.equal(canRequestSupport(account(3, 'ADMIN')), true)
  assert.equal(canRequestSupport(account(3, 'ADMIN', 'TECHNICIAN')), true)
})

test('only technicians can view and claim a new ticket in the unassigned queue', () => {
  const queued = { ...ticket, status: 'NEW', assignee: null }
  const access = ticketPermissions(account(2, 'TECHNICIAN'), queued)
  assert.equal(access.view, true)
  assert.equal(access.claim, true)
  for (const action of ['edit', 'assign', 'cancel', 'comment', 'support']) assert.equal(access[action], false, action)
  const unrelated = ticketPermissions(account(3, 'EMPLOYEE'), queued)
  assert.equal(unrelated.view, false)
  assert.equal(unrelated.claim, false)
  assert.equal(ticketPermissions(account(2, 'TECHNICIAN'), { ...queued, status: 'IN_PROGRESS' }).view, false)
})

test('the requester can comment while waiting but cannot edit or cancel after processing starts', () => {
  const access = ticketPermissions(account(1, 'EMPLOYEE'), { ...ticket, status: 'WAITING_FOR_USER' })
  assert.equal(access.view, true)
  assert.equal(access.comment, true)
  for (const action of ['edit', 'cancel', 'assign', 'claim', 'support']) assert.equal(access[action], false, action)
})

for (const status of ['COMPLETED', 'CANCELLED']) {
  test(`${status} tickets are read-only for the requester, assignee and admin`, () => {
    for (const user of [account(1, 'EMPLOYEE'), account(2, 'TECHNICIAN'), account(3, 'ADMIN')]) {
      const access = ticketPermissions(user, { ...ticket, status })
      assert.equal(access.view, true)
      assert.equal(access.terminal, true)
      for (const action of ['edit', 'assign', 'claim', 'cancel', 'comment']) assert.equal(access[action], false, action)
    }
  })
}

test('API string IDs and numeric IDs grant the same ownership and assignment permissions', () => {
  const stringTicket = { ...ticket, requester: { id: '1' }, assignee: { id: '2' } }
  assert.deepEqual(ticketPermissions(account(1, 'EMPLOYEE'), stringTicket), ticketPermissions(account(1, 'EMPLOYEE'), ticket))
  assert.deepEqual(ticketPermissions(account('2', 'TECHNICIAN'), ticket), ticketPermissions(account(2, 'TECHNICIAN'), ticket))
})

test('avatar initials preserve Vietnamese letters and ignore the demo suffix', () => {
  assert.equal(avatarInitials({ fullName: 'Trần Minh Ánh (Demo)', username: 'demo' }), 'MÁ')
  assert.equal(avatarInitials({ fullName: 'Nguyễn Ánh', username: 'demo' }), 'NÁ')
  assert.equal(avatarInitials({ fullName: '   ', username: 'demo' }), 'DE')
})
