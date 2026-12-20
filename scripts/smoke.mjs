import assert from 'node:assert/strict'

const base = 'http://127.0.0.1:8080'
const health = await fetch(`${base}/api/v1/health`)
assert.equal(health.status, 200)
assert.match(health.headers.get('content-type') ?? '', /^application\/json/)
assert.deepEqual(await health.json(), { status: 'ok' })

const unregistered = await fetch(`${base}/api/v1/admin/customers`)
assert.equal(unregistered.status, 404)
const body = await unregistered.json()
assert.equal(body.code, 'not_found')
assert.equal(body.requestId, unregistered.headers.get('x-request-id'))

const privateFile = await fetch(`${base}/composer.json`)
assert.equal(privateFile.status, 404)

const loginHeaders = {
  'Content-Type': 'application/json',
  Origin: process.env.ADMIN_ORIGIN || 'http://127.0.0.1:5173',
}
const invalidLogin = await fetch(`${base}/api/v1/admin/session`, {
  method: 'POST',
  headers: loginHeaders,
  body: JSON.stringify({ organization: '' }),
})
assert.equal(invalidLogin.status, 422)
assert.equal((await invalidLogin.json()).code, 'invalid_login_fields')

const oversizedLogin = await fetch(`${base}/api/v1/admin/session`, {
  method: 'POST',
  headers: loginHeaders,
  body: JSON.stringify({ organization: 'a'.repeat(4096) }),
})
assert.equal(oversizedLogin.status, 413)
assert.equal((await oversizedLogin.json()).code, 'request_too_large')

console.log('Local API and reverse proxy checks passed.')
