import { randomBytes } from 'node:crypto'
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs'

const file = new URL('../.env', import.meta.url)
const value = () => randomBytes(32).toString('hex')

try {
  writeFileSync(file, `DB_PASSWORD=${value()}\nDB_ROOT_PASSWORD=${value()}\nADMIN_SECRET_KEY=${value()}\n`, {
    flag: 'wx',
    mode: 0o600,
  })
  console.log('Created the local .env file.')
} catch (error) {
  if (error.code !== 'EEXIST') throw error
  if (!/^ADMIN_SECRET_KEY=.+$/m.test(readFileSync(file, 'utf8'))) {
    appendFileSync(file, `\nADMIN_SECRET_KEY=${value()}\n`)
    console.log('Added the local admin encryption key to .env.')
  } else {
    console.log('Using the existing local .env file.')
  }
}
