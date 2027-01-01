export class GalatApi extends Error {
    constructor(
        message: string,
        readonly kode: number,
        readonly isi: Record<string, unknown> | null,
    ) {
        super(message);
    }

    /** Pesan pertama per kolom dari validasi server. */
    get kolom(): Record<string, string> {
        const galat = (this.isi?.errors ?? {}) as Record<string, string[]>;

        return Object.fromEntries(Object.entries(galat).map(([k, v]) => [k, v[0]]));
    }
}

function tokenCsrf(): string {
    const cocok = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return cocok ? decodeURIComponent(cocok[1]) : '';
}

type Opsi = { method?: string; body?: unknown; signal?: AbortSignal };

/** Satu pintu untuk semua permintaan JSON ke server, termasuk token CSRF. */
export async function ambil<T>(url: string, { method = 'GET', body, signal }: Opsi = {}): Promise<T> {
    const berkas = body instanceof FormData;
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (method !== 'GET') headers['X-XSRF-TOKEN'] = tokenCsrf();
    if (body !== undefined && !berkas) headers['Content-Type'] = 'application/json';

    let respons: Response;
    try {
        respons = await fetch(url, {
            method,
            headers,
            signal,
            body: body === undefined ? undefined : berkas ? (body as FormData) : JSON.stringify(body),
        });
    } catch (alasan) {
        if (signal?.aborted) throw alasan;
        throw new GalatApi('Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.', 0, null);
    }

    const isi = (await respons.json().catch(() => null)) as Record<string, unknown> | null;

    if (!respons.ok) {
        const pesan = respons.status === 401 || respons.status === 419
            ? 'Sesi sudah berakhir. Muat ulang halaman, lalu masuk lagi.'
            : respons.status === 413
                ? 'Berkas terlalu besar untuk server. Pakai berkas yang lebih kecil.'
            : respons.status >= 500
                ? 'Server sedang bermasalah. Coba lagi sebentar lagi.'
                : ((isi?.message ?? isi?.pesan ?? isi?.error) as string | undefined);
        throw new GalatApi(pesan ?? 'Permintaan gagal diproses. Coba lagi.', respons.status, isi);
    }

    return isi as T;
}
