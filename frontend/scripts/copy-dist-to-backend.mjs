import { cpSync, existsSync, rmSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

// Derlenmiş SPA'yı Laravel'in public klasörüne kopyalar:
// tek `php artisan serve` ile panel + API aynı origin'den çalışır.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const dist = resolve(root, 'dist')
const target = resolve(root, '..', 'backend', 'public')

if (!existsSync(resolve(dist, 'index.html'))) {
  console.error('dist/index.html yok. Önce "npm run build" çalıştırın.')
  process.exit(1)
}

for (const entry of ['index.html', 'assets', 'manifest.webmanifest', 'icon.svg', 'sw.js']) {
  const source = resolve(dist, entry)

  if (existsSync(source)) {
    // Eski hash'li parçaları bırakma: her derlemede assets klasörünü tazele.
    const destination = resolve(target, entry)
    if (entry === 'assets') {
      rmSync(destination, { recursive: true, force: true })
    }
    cpSync(source, destination, { recursive: true })
    console.log(`kopyalandı: ${entry}`)
  }
}

console.log('Hazır: cd backend && php artisan serve → http://127.0.0.1:8000')
