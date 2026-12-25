/** Resolves with the JSON body; rejects with the server's `error` message (whole body as `body`). */
async function request(url, options) {
    const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', ...options.headers } })
    if (response.status === 401) {
        location.assign('/login')
        return new Promise(() => {})
    }
    const body = await response.json().catch(() => ({}))
    if (!response.ok) throw Object.assign(new Error(body.error ?? `Anfrage fehlgeschlagen (${response.status})`), { body })
    return body
}

export const getJson = (url, options = {}) => request(url, options)

export const postJson = (url, data = {}) =>
    request(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify(data),
    })
