// Uses the official library of Google for Node against this server.
// ALMIRAH_URL=http://127.0.0.1:8000 ALMIRAH_KEY=alm_... node tests/clients/node.mjs
import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { Readable } from 'node:stream'
import { auth, drive as Drive } from '@googleapis/drive'

const client = new auth.OAuth2()
client.setCredentials({ access_token: process.env.ALMIRAH_KEY })
const drive = Drive({ version: 'v3', auth: client, rootUrl: process.env.ALMIRAH_URL + '/' })

const about = await drive.about.get({ fields: 'user,storageQuota' })
assert.match(about.data.user.emailAddress, /@/)

const folder = await drive.files.create({ requestBody: { name: 'From Node', mimeType: 'application/vnd.google-apps.folder' }, fields: 'id' })
const parents = [folder.data.id]
const bytes = randomBytes(3_000_000)
const file = await drive.files.create({ requestBody: { name: 'random.bin', parents }, media: { mimeType: 'application/octet-stream', body: Readable.from([bytes]) }, fields: 'id,size,parents' })
assert.equal(file.data.size, String(bytes.length))
assert.deepEqual(file.data.parents, parents)

const back = await drive.files.get({ fileId: file.data.id, alt: 'media' }, { responseType: 'arraybuffer' })
assert.deepEqual(Buffer.from(back.data), bytes)

await drive.files.update({ fileId: file.data.id, requestBody: { name: 'renamed.txt' }, media: { mimeType: 'text/plain', body: 'second version' } })
const revisions = await drive.revisions.list({ fileId: file.data.id, fields: 'revisions(id,size)' })
assert.deepEqual(revisions.data.revisions.map(r => r.size), [String(bytes.length), '14'])

const list = await drive.files.list({ q: `'${folder.data.id}' in parents and name contains 'renamed' and trashed = false`, fields: 'files(id,name,mimeType)' })
assert.deepEqual(list.data.files, [{ id: file.data.id, name: 'renamed.txt', mimeType: 'text/plain' }])

const permission = await drive.permissions.create({ fileId: file.data.id, requestBody: { type: 'anyone', role: 'reader' }, fields: 'id,type' })
assert.equal(permission.data.type, 'anyone')
await drive.permissions.delete({ fileId: file.data.id, permissionId: permission.data.id })

const comment = await drive.comments.create({ fileId: file.data.id, requestBody: { content: 'Looks good' }, fields: 'id,content' })
assert.equal(comment.data.content, 'Looks good')

const copy = await drive.files.copy({ fileId: file.data.id, requestBody: { name: 'copy.txt' }, fields: 'id,parents' })
assert.deepEqual(copy.data.parents, parents)
await drive.files.delete({ fileId: folder.data.id })
await assert.rejects(drive.files.get({ fileId: copy.data.id }), error => error.status === 404 && /File not found/.test(error.message))
console.log('Google client for Node: ok')
