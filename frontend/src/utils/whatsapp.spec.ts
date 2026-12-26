import { describe, expect, it } from 'vitest'
import { appointmentWhatsAppMessage, normalizeWhatsAppPhone, whatsAppUrl } from './whatsapp'

describe('normalizeWhatsAppPhone', () => {
  it.each([
    ['0500 000 00 01', '905000000001'],
    ['+90 500 000 00 01', '905000000001'],
    ['5000000001', '905000000001'],
    ['0090 500 000 00 01', '905000000001'],
  ])('%s → %s', (input, expected) => {
    expect(normalizeWhatsAppPhone(input)).toBe(expected)
  })

  it('boş numarada null döner', () => {
    expect(normalizeWhatsAppPhone('')).toBeNull()
    expect(normalizeWhatsAppPhone(null)).toBeNull()
  })
})

describe('whatsAppUrl', () => {
  it('mesajı kodlar', () => {
    expect(whatsAppUrl('0500 000 00 01', 'Merhaba dünya')).toBe(
      'https://wa.me/905000000001?text=Merhaba%20d%C3%BCnya',
    )
  })

  it('numara yoksa boş döner', () => {
    expect(whatsAppUrl(null, 'x')).toBe('')
  })
})

describe('appointmentWhatsAppMessage', () => {
  it('hazır şablonu doldurur', () => {
    expect(
      appointmentWhatsAppMessage({
        patient: 'Ayşe Yılmaz',
        date: '18.12.2026',
        time: '14:00',
      }),
    ).toBe(
      'Merhaba Ayşe Yılmaz, 18.12.2026 saat 14:00 randevunuzu hatırlatmak isteriz. Değişiklik için bize yazabilirsiniz. — LittClinic',
    )
  })
})
