#!/usr/bin/env node
import { tick } from './agent.js'
import { createApi } from './api.js'
import { loadConfig } from './config.js'
import { createSpool } from './spool.js'
import { createTransport } from './transport.js'

const configArg = process.argv.slice(2).find((arg) => !arg.startsWith('--'))
const config = loadConfig(configArg ?? './config.json')

if (!config.deviceToken) {
  console.error('Device token eksik. Yönetim panelinden yazıcı cihazı oluşturup token\'ı config.json içine yazın.')
  process.exit(1)
}

const api = createApi(config)
const transport = createTransport(config.transport)
const spool = createSpool(config.spoolDir)

if (process.argv.includes('--test')) {
  await transport.print(
    'N\nq400\nQ200,24\nD15\nS2\nA40,4,0,4,1,1,N,"LITTCLINIC"\nA40,40,0,3,1,1,N,"TEST BASKI"\nA40,66,0,2,1,1,N,"AGENT TEST"\nB40,104,0,1,2,4,28,B,"TEST0001"\nP1\n',
    { id: 'test' },
  )
  console.log('Test baskısı gönderildi.')
  process.exit(0)
}

console.log(`LittClinic printer agent v0.1.0 → ${config.apiUrl} (poll: ${config.pollIntervalMs} ms, transport: ${config.transport.mode})`)

let running = true
process.on('SIGINT', () => {
  running = false
})

const once = process.argv.includes('--once')

while (running) {
  try {
    const result = await tick({ api, transport, spool })

    if (result.printed) {
      console.log(`İş #${result.jobId} basıldı.`)
    } else if (result.error) {
      console.warn(`İş #${result.jobId} başarısız: ${result.error} (iş yerel kuyrukta korunuyor)`)
    } else if (result.skipped) {
      console.log(`İş #${result.jobId} daha önce basılmış; tekrar basılmadı.`)
    }
  } catch (error) {
    console.error('Agent döngü hatası:', error.message)
  }

  if (once) {
    break
  }

  await new Promise((resolve) => setTimeout(resolve, config.pollIntervalMs))
}
