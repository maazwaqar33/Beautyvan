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

console.log('Local API and reverse proxy checks passed.')
