<script lang="ts">
    import { tampilanStatus } from '@/lib/panen';

    let { status, besar = false }: { status: string | undefined; besar?: boolean } = $props();

    const t = $derived(tampilanStatus(status));
</script>

<span class="lencana {t.nada}" class:besar>
    <span class="ikon" aria-hidden="true">{t.ikon}</span>{t.judul}
</span>

<style>
    .lencana { display: inline-flex; align-items: center; gap: 7px; width: fit-content; padding: 4px 11px 4px 5px; border-radius: 999px; font-size: 14px; font-weight: 700; white-space: nowrap; background: var(--soft); color: var(--text2); }
    .ikon { display: grid; place-items: center; width: 20px; height: 20px; border-radius: 50%; background: #55647a; color: #fff; font-size: 12px; font-weight: 800; }
    .besar { padding: 0; background: none; font-size: clamp(26px, 7vw, 36px); font-weight: 800; letter-spacing: -0.02em; gap: 12px; white-space: normal; line-height: 1.1; }
    .besar .ikon { width: 40px; height: 40px; font-size: 21px; flex: none; }
    .baik { background: var(--ok-bg); color: #0f5c37; }
    .baik .ikon { background: var(--ok); }
    .hampir { background: var(--blue-bg); color: #074f9f; }
    .hampir .ikon { background: #0759b5; }
    .periksa { background: var(--warn-bg); color: #7d4a04; }
    .periksa .ikon { background: #8a5204; }
    .besar.baik, .besar.hampir, .besar.periksa { background: none; }
</style>
