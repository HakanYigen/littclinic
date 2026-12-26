/**
 * Printer Agent API istemcisi. Cihaz token'ı ile kimlik doğrular;
 * yalnızca /printer/agent uçlarını çağırır.
 */
export function createApi({ apiUrl, deviceToken, fetchImpl = fetch }) {
  async function call(path, body = {}) {
    const response = await fetchImpl(`${apiUrl}/api/v1/printer/agent${path}`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Authorization: `Bearer ${deviceToken}`,
      },
      body: JSON.stringify(body),
    })

    if (response.status === 204) {
      return null
    }

    const payload = await response.json().catch(() => null)

    if (!response.ok) {
      throw new Error(`API ${response.status}: ${payload?.message ?? 'istek başarısız'}`)
    }

    return payload?.data ?? null
  }

  return {
    heartbeat: (info) => call('/heartbeat', info),
    claim: () => call('/claim'),
    ack: (jobId, result) => call(`/jobs/${jobId}/ack`, result),
  }
}
