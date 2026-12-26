/**
 * Türkçe biçimlendirme yardımcıları.
 * Para: 1.000,00 ₺ · tam sayı: 1.000
 */

export function formatMoney(value: string | number | null | undefined, withCurrency = true): string {
  if (value === null || value === undefined || value === '') {
    return '—'
  }

  const number = typeof value === 'number' ? value : Number(String(value).replace(',', '.'))

  if (Number.isNaN(number)) {
    return String(value)
  }

  const formatted = new Intl.NumberFormat('tr-TR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(number)

  return withCurrency ? `${formatted} ₺` : formatted
}

export function formatSignedMoney(value: string | number, direction: 'in' | 'out'): string {
  const number = typeof value === 'number' ? value : Number(value)
  const absolute = Number.isNaN(number) ? value : Math.abs(number)
  const sign = direction === 'in' ? '+' : '−'

  return `${sign}${formatMoney(absolute)}`
}

export function formatInteger(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') {
    return '—'
  }

  const number = Number(value)

  return Number.isNaN(number) ? String(value) : new Intl.NumberFormat('tr-TR').format(number)
}

export function isNegative(value: string | number | null | undefined): boolean {
  if (value === null || value === undefined || value === '') {
    return false
  }

  return Number(String(value).replace(',', '.')) < 0
}
