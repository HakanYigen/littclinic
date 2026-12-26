/**
 * WhatsApp tıklama bağlantıları.
 *
 * wa.me ülke kodu beklediği için "0500 …" biçimi doğrudan verilirse numara
 * +53 (Küba) olarak yorumlanır. Bu yardımcı TR numaralarını "905…" biçimine
 * çevirir (backend'deki App\Shared\Support\WhatsApp ile aynı kurallar).
 */
export function normalizeWhatsAppPhone(phone?: string | null): string | null {
  let digits = (phone ?? '').replace(/\D+/g, '')

  if (digits === '') {
    return null
  }

  if (digits.startsWith('00')) {
    digits = digits.slice(2)
  }

  if (digits.length === 11 && digits.startsWith('0')) {
    return `90${digits.slice(1)}`
  }

  if (digits.length === 12 && digits.startsWith('90')) {
    return digits
  }

  if (digits.length === 10 && digits.startsWith('5')) {
    return `90${digits}`
  }

  return digits
}

export function whatsAppUrl(phone?: string | null, message?: string): string {
  const digits = normalizeWhatsAppPhone(phone)

  if (digits === null) {
    return ''
  }

  const url = `https://wa.me/${digits}`

  return message ? `${url}?text=${encodeURIComponent(message)}` : url
}

interface AppointmentMessageParams {
  patient: string
  date: string
  time: string
  clinic?: string
}

/** Randevu hatırlatma/iletişim şablonu (manuel gönderim). */
export function appointmentWhatsAppMessage({
  patient,
  date,
  time,
  clinic = 'LittClinic',
}: AppointmentMessageParams): string {
  return `Merhaba ${patient}, ${date} saat ${time} randevunuzu hatırlatmak isteriz. Değişiklik için bize yazabilirsiniz. — ${clinic}`
}
