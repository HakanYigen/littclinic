export const AGENT_VERSION = '0.1.0'

/**
 * Tek bir agent turu: heartbeat → iş al → (daha önce basılmadıysa) spool'a
 * yaz → yazıcıya gönder → sonucu bildir (ack).
 *
 * Baskı hatasında iş yerel spool'da kalır ve sunucuya başarısızlık bildirilir;
 * sunucu işi yeniden kuyruğa alabilir. Aynı iş ikinci kez teslim edilirse
 * (ack kaybı vb.) "done" kaydı sayesinde tekrar basılmaz.
 */
export async function tick({ api, transport, spool }) {
  await api.heartbeat({ agent_version: AGENT_VERSION })

  const job = await api.claim()

  if (!job) {
    return { printed: false, skipped: false }
  }

  if (spool.isDone(job.id)) {
    await api.ack(job.id, { success: true, agent_version: AGENT_VERSION })

    return { printed: false, skipped: true, jobId: job.id }
  }

  spool.save(job)

  try {
    await transport.print(job.payload, job)
    spool.markDone(job.id)
    await api.ack(job.id, { success: true, agent_version: AGENT_VERSION })

    return { printed: true, skipped: false, jobId: job.id }
  } catch (error) {
    const message = String(error?.message ?? error)
    await api.ack(job.id, { success: false, error: message, agent_version: AGENT_VERSION })

    return { printed: false, skipped: false, jobId: job.id, error: message }
  }
}
