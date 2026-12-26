import { spawn } from 'node:child_process'
import fs from 'node:fs'
import net from 'node:net'
import os from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const RAW_PRINT_SCRIPT = fileURLToPath(new URL('../scripts/raw-print.ps1', import.meta.url))
const USB_RAW_PRINT_SCRIPT = fileURLToPath(new URL('../scripts/usb-raw-print.ps1', import.meta.url))

function runPowerShell(args) {
  return new Promise((resolve, reject) => {
    const child = spawn('powershell.exe', args, { windowsHide: true })
    let stdout = ''
    let stderr = ''

    child.stdout.on('data', (chunk) => { stdout += chunk })
    child.stderr.on('data', (chunk) => { stderr += chunk })
    child.on('error', reject)
    child.on('close', (code) => {
      if (code === 0) {
        resolve(stdout.trim())
      } else {
        reject(new Error(stderr.trim() || stdout.trim() || `PowerShell çıkış kodu ${code}`))
      }
    })
  })
}

/**
 * Yazıcıya ulaşım katmanı.
 * - usb: USB/yerel Zebra yazıcıya Windows spooler'ı atlanarak doğrudan ham
 *   (RAW) EPL2 baytları gönderilir. Sürücü RAW işi yutuyorsa önerilen mod.
 * - windows: USB/yerel Zebra yazıcıya Windows yazdırma kuyruğu üzerinden ham
 *   (RAW) EPL2 baytları gönderilir.
 * - tcp: Zebra yazıcı ağda ise ham EPL2 baytları 9100 portuna gönderilir.
 * - file: yazıcı yokken/test için etiket .epl dosyasına yazılır.
 * Driver arayüzü sayesinde ileride farklı Zebra modelleri eklenebilir.
 */
export function createTransport(config, deps = {}) {
  const powershell = deps.runPowerShell ?? runPowerShell

  if (config.mode === 'usb') {
    return {
      print(payload, job) {
        const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'littclinic-usb-print-'))
        const file = path.join(dir, `job-${job?.id ?? 'test'}.epl`)
        fs.writeFileSync(file, payload, 'latin1')

        const args = [
          '-NoProfile',
          '-NonInteractive',
          '-ExecutionPolicy', 'Bypass',
          '-File', USB_RAW_PRINT_SCRIPT,
          '-InputFile', file,
        ]

        if (config.devicePath) {
          args.push('-DevicePath', config.devicePath)
        } else {
          args.push('-PortName', config.portName || 'USB001')
        }

        return powershell(args).finally(() => {
          fs.rmSync(dir, { recursive: true, force: true })
        })
      },
    }
  }

  if (config.mode === 'windows') {
    return {
      print(payload, job) {
        const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'littclinic-print-'))
        const file = path.join(dir, `job-${job?.id ?? 'test'}.epl`)
        fs.writeFileSync(file, payload, 'latin1')

        return powershell([
          '-NoProfile',
          '-NonInteractive',
          '-ExecutionPolicy', 'Bypass',
          '-File', RAW_PRINT_SCRIPT,
          '-PrinterName', config.printerName,
          '-File', file,
        ]).finally(() => {
          fs.rmSync(dir, { recursive: true, force: true })
        })
      },
    }
  }

  if (config.mode === 'tcp') {
    return {
      print(payload) {
        return new Promise((resolve, reject) => {
          const socket = net.connect(config.port, config.host, () => {
            socket.write(payload, 'latin1', () => socket.end())
          })

          socket.setTimeout(5000, () => socket.destroy(new Error('TCP zaman aşımı')))
          socket.on('close', resolve)
          socket.on('error', reject)
        })
      },
    }
  }

  return {
    async print(payload, job) {
      fs.mkdirSync(config.fileDir, { recursive: true })
      fs.writeFileSync(path.join(config.fileDir, `job-${job.id}.epl`), payload, 'latin1')
    },
  }
}
