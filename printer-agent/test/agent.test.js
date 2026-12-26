import assert from 'node:assert/strict'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import test from 'node:test'
import { tick } from '../src/agent.js'
import { createSpool } from '../src/spool.js'
import { createTransport } from '../src/transport.js'

function fakeApi(jobs) {
  const acks = []

  return {
    acks,
    async heartbeat() {},
    async claim() {
      return jobs.shift() ?? null
    },
    async ack(id, result) {
      acks.push({ id, result })
    },
  }
}

function tempSpool() {
  return createSpool(fs.mkdtempSync(path.join(os.tmpdir(), 'littclinic-spool-')))
}

test('başarılı baskı: yazıcıya gönderilir, ack success, iş bitti olarak işaretlenir', async () => {
  const printed = []
  const transport = {
    async print(payload, job) {
      printed.push(job.id)
    },
  }
  const spool = tempSpool()
  const api = fakeApi([{ id: 5, payload: 'N\nP1\n' }])

  const result = await tick({ api, transport, spool })

  assert.equal(result.printed, true)
  assert.deepEqual(printed, [5])
  assert.deepEqual(api.acks, [{ id: 5, result: { success: true, agent_version: '0.1.0' } }])
  assert.equal(spool.isDone(5), true)
})

test('baskı hatası: ack failure, iş spool\'da korunur (kaybolmaz)', async () => {
  const transport = {
    async print() {
      throw new Error('yazıcı kapalı')
    },
  }
  const spool = tempSpool()
  const api = fakeApi([{ id: 7, payload: 'N\nP1\n' }])

  const result = await tick({ api, transport, spool })

  assert.equal(result.printed, false)
  assert.equal(api.acks[0].result.success, false)
  assert.match(api.acks[0].result.error, /yazıcı kapalı/)
  assert.equal(spool.isDone(7), false)
  assert.equal(spool.pending(7), true)
})

test('aynı iş ikinci kez gelirse yeniden basılmaz (mükerrer baskı önleme)', async () => {
  const spool = tempSpool()
  spool.save({ id: 9, payload: 'N\nP1\n' })
  spool.markDone(9)

  const printed = []
  const transport = {
    async print(payload, job) {
      printed.push(job.id)
    },
  }
  const api = fakeApi([{ id: 9, payload: 'N\nP1\n' }])

  const result = await tick({ api, transport, spool })

  assert.equal(printed.length, 0)
  assert.equal(result.skipped, true)
  assert.deepEqual(api.acks, [{ id: 9, result: { success: true, agent_version: '0.1.0' } }])
})

test('kuyruk boşsa yazıcı çağrılmaz', async () => {
  const spool = tempSpool()
  const api = fakeApi([])
  const transport = {
    async print() {
      throw new Error('çağrılmamalı')
    },
  }

  const result = await tick({ api, transport, spool })

  assert.equal(result.printed, false)
  assert.equal(api.acks.length, 0)
})

test('file transport EPL2 içeriğini diske yazar', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'littclinic-printed-'))
  const transport = createTransport({ mode: 'file', fileDir: dir })

  await transport.print('N\nq200\nQ400,24\nP1\n', { id: 3 })

  const content = fs.readFileSync(path.join(dir, 'job-3.epl'), 'latin1')
  assert.match(content, /q200/)
  assert.match(content, /P1/)
})

test('windows transport EPL2 baytlarını yazıcı adıyla PowerShell yardımcısına iletir', async () => {
  const calls = []
  const transport = createTransport(
    { mode: 'windows', printerName: 'ZDesigner TLP 2844' },
    {
      runPowerShell: async (args) => {
        calls.push(args)
        // İlk -File PowerShell seçeneği, sonuncusu script'in veri dosyası parametresidir.
        const fileIndex = args.lastIndexOf('-File') + 1
        // Geçici dosya, çağrı çözülünce silinir; içeriği burada okuyoruz.
        assert.equal(fs.readFileSync(args[fileIndex], 'latin1'), 'N\nP1\n')
      },
    },
  )

  await transport.print('N\nP1\n', { id: 4 })

  assert.equal(calls.length, 1)
  assert.equal(calls[0][calls[0].indexOf('-PrinterName') + 1], 'ZDesigner TLP 2844')
  assert.match(calls[0][calls[0].lastIndexOf('-File') + 1], /job-4\.epl$/)
})

test('windows transport yazdırma hatasını yukarı taşır', async () => {
  const transport = createTransport(
    { mode: 'windows', printerName: 'ZDesigner TLP 2844' },
    { runPowerShell: async () => { throw new Error('Yazıcı açılamadı') } },
  )

  await assert.rejects(() => transport.print('N\nP1\n', { id: 5 }), /Yazıcı açılamadı/)
})

test('usb transport EPL2 baytlarını port adıyla doğrudan USB yardımcısına iletir', async () => {
  const calls = []
  const transport = createTransport(
    { mode: 'usb', portName: 'USB001' },
    {
      runPowerShell: async (args) => {
        calls.push(args)
        const fileIndex = args.lastIndexOf('-InputFile') + 1
        assert.equal(fs.readFileSync(args[fileIndex], 'latin1'), 'N\nP1\n')
      },
    },
  )

  await transport.print('N\nP1\n', { id: 6 })

  assert.equal(calls.length, 1)
  assert.match(calls[0][calls[0].indexOf('-File') + 1], /usb-raw-print\.ps1$/)
  assert.equal(calls[0][calls[0].indexOf('-PortName') + 1], 'USB001')
  assert.match(calls[0][calls[0].lastIndexOf('-InputFile') + 1], /job-6\.epl$/)
})

test('usb transport cihaz yolu verilirse port adı yerine onu kullanır', async () => {
  const calls = []
  const devicePath = '\\\\?\\usb#vid_0a5f&pid_000a#41j124004013#{28d78fad-5a12-11d1-ae5b-0000f803a8c2}'
  const transport = createTransport(
    { mode: 'usb', portName: 'USB001', devicePath },
    { runPowerShell: async (args) => { calls.push(args) } },
  )

  await transport.print('N\nP1\n', { id: 7 })

  assert.equal(calls[0][calls[0].indexOf('-DevicePath') + 1], devicePath)
  assert.equal(calls[0].includes('-PortName'), false)
})

test('usb transport yazdırma hatasını yukarı taşır', async () => {
  const transport = createTransport(
    { mode: 'usb', portName: 'USB001' },
    { runPowerShell: async () => { throw new Error('USB yazıcı açılamadı') } },
  )

  await assert.rejects(() => transport.print('N\nP1\n', { id: 8 }), /USB yazıcı açılamadı/)
})
