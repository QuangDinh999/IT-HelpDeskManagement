import assert from 'node:assert/strict'
import { test } from 'node:test'
import { avatarInitials, canRequestSupport, ticketPermissions } from './helpdesk.js'

const account = (id, ...roles) => ({ id, roles: roles.map(name => ({ name })) })
const ticket = { status: 'ASSIGNED', requester: { id: 1 }, assignee: { id: 2 } }

test('TC-TKT-16 technicians assigned to the ticket can support it but cannot edit its fields', () => {
  const access = ticketPermissions(account(2, 'TECHNICIAN'), ticket)
  assert.equal(access.edit, false)
  assert.equal(access.assign, true)
  assert.equal(access.support, true)
  assert.equal(access.comment, true)
})

test('TC-TKT-15 handoff moves support actions from the previous to the new assignee', () => {
  const transferred = { ...ticket, status: 'IN_PROGRESS', assignee: { id: 3 } }
  const previous = ticketPermissions(account(2, 'TECHNICIAN'), transferred)
  const current = ticketPermissions(account(3, 'TECHNICIAN'), transferred)
  for (const action of ['view', 'assign', 'support', 'comment']) {
    assert.equal(previous[action], false, action)
    assert.equal(current[action], true, action)
  }
  assert.equal(previous.edit, false)
  assert.equal(current.edit, false)
})

test('technician requester cannot bypass editing restriction and admin role retains editing', () => {
  assert.equal(ticketPermissions(account(1, 'TECHNICIAN', 'EMPLOYEE'), ticket).edit, false)
  assert.equal(ticketPermissions(account(1, 'EMPLOYEE'), ticket).edit, true)
  assert.equal(ticketPermissions(account(1, 'EMPLOYEE'), { ...ticket, status: 'IN_PROGRESS' }).edit, false)
  assert.equal(ticketPermissions(account(2, 'ADMIN', 'TECHNICIAN'), ticket).edit, true)
  assert.equal(ticketPermissions(account(2, 'ADMIN'), { ...ticket, status: 'COMPLETED' }).edit, false)
})

test('TC-RAG-06 technician cannot create tickets or use the chatbot, including with an employee role', () => {
  assert.equal(canRequestSupport(account(2, 'TECHNICIAN')), false)
  assert.equal(canRequestSupport(account(2, 'TECHNICIAN', 'EMPLOYEE')), false)
  assert.equal(canRequestSupport(account(1, 'EMPLOYEE')), true)
  assert.equal(canRequestSupport(account(3, 'ADMIN')), true)
  assert.equal(canRequestSupport(account(3, 'ADMIN', 'TECHNICIAN')), true)
})

test('TC-TKT-04 and TC-TKT-13 the unassigned queue allows technician self-claim and hides unrelated tickets from employees', () => {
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

test('TC-TKT-09, TC-TKT-17 and TC-TKT-18 requester can comment on active tickets and cancel before processing', () => {
  const owner = account(1, 'EMPLOYEE')
  for (const status of ['NEW', 'ASSIGNED', 'IN_PROGRESS', 'WAITING_FOR_USER']) {
    const access = ticketPermissions(owner, { ...ticket, status, assignee: status === 'NEW' ? null : ticket.assignee })
    const early = status === 'NEW' || status === 'ASSIGNED'
    assert.equal(access.view, true, status)
    assert.equal(access.comment, true, status)
    assert.equal(access.edit, early, status)
    assert.equal(access.cancel, early, status)
    for (const action of ['assign', 'claim', 'support']) assert.equal(access[action], false, `${status}: ${action}`)
  }
})

for (const status of ['COMPLETED', 'CANCELLED']) {
  test(`TC-TKT-11 and TC-TKT-17 ${status} tickets are read-only for the requester, assignee and admin`, () => {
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
