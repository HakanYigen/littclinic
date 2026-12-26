import fs from 'node:fs'

/**
 * Yapılandırma: config.json (veya env değişkenleri).
 * Device token yönetim panelinden yalnızca bir kez gösterilir.
 */
export function loadConfig(configPath = './config.json') {
  // Windows araçları BOM'lu UTF-8 yazabilir; JSON.parse öncesi temizle.
  const raw = fs.existsSync(configPath)
    ? JSON.parse(fs.readFileSync(configPath, 'utf8').replace(/^\uFEFF/, ''))
    : {}

  return {
    apiUrl: process.env.LITTCLINIC_API_URL ?? raw.apiUrl ?? 'http://127.0.0.1:8000',
    deviceToken: process.env.LITTCLINIC_DEVICE_TOKEN ?? raw.deviceToken ?? '',
    pollIntervalMs: Number(process.env.LITTCLINIC_POLL_MS ?? raw.pollIntervalMs ?? 5000),
    heartbeatIntervalMs: Number(raw.heartbeatIntervalMs ?? 60000),
    spoolDir: process.env.LITTCLINIC_SPOOL_DIR ?? raw.spoolDir ?? './spool',
    transport: {
      mode: process.env.LITTCLINIC_PRINT_MODE ?? raw.transport?.mode ?? 'file',
      fileDir: raw.transport?.fileDir ?? './printed',
      printerName: process.env.LITTCLINIC_PRINTER_NAME ?? raw.transport?.printerName ?? '',
      portName: process.env.LITTCLINIC_PRINTER_PORT ?? raw.transport?.portName ?? 'USB001',
      devicePath: process.env.LITTCLINIC_USB_DEVICE_PATH ?? raw.transport?.devicePath ?? '',
      host: raw.transport?.host ?? '127.0.0.1',
      port: Number(raw.transport?.port ?? 9100),
    },
  }
}
