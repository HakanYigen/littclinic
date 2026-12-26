import fs from 'node:fs'
import path from 'node:path'

/**
 * Yerel güvenli kuyruk: iş yazıcıya gitmeden önce diske yazılır; başarılı
 * baskı "done" olarak işaretlenir. Bağlantı kopsa bile iş kaybolmaz ve
 * aynı iş ikinci kez basılmaz.
 */
export function createSpool(dir) {
  fs.mkdirSync(dir, { recursive: true })

  const doneDir = path.join(dir, 'done')
  fs.mkdirSync(doneDir, { recursive: true })

  const statePath = path.join(dir, 'state.json')
  const readState = () => (fs.existsSync(statePath) ? JSON.parse(fs.readFileSync(statePath, 'utf8')) : {})
  const writeState = (state) => fs.writeFileSync(statePath, JSON.stringify(state))

  const jobPath = (jobId) => path.join(dir, `job-${jobId}.epl`)

  return {
    save(job) {
      fs.writeFileSync(jobPath(job.id), job.payload, 'latin1')
    },
    isDone(jobId) {
      return Boolean(readState()[jobId])
    },
    markDone(jobId) {
      const state = readState()
      state[jobId] = new Date().toISOString()
      writeState(state)

      if (fs.existsSync(jobPath(jobId))) {
        fs.renameSync(jobPath(jobId), path.join(doneDir, `job-${jobId}.epl`))
      }
    },
    pending(jobId) {
      return fs.existsSync(jobPath(jobId))
    },
  }
}
