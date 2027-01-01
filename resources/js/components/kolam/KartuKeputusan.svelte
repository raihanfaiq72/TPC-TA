<script lang="ts">
    import { angka, tampilanStatus, type StatusPanen } from '@/lib/panen';
    import LencanaStatus from './LencanaStatus.svelte';

    let { status, onaksi, rayakan = false, unggahan = false }: { status: StatusPanen; onaksi: () => void; rayakan?: boolean; unggahan?: boolean } = $props();

    const TOMBOL = { timbang: 'Timbang ikan', periksa_air: 'Lihat kualitas air', lihat_rencana: 'Lihat rencana panen', ubah_target: 'Ubah target' };
    const persen = $derived(Math.min(100, Math.max(0, status.persen_target)));
</script>

<section class="kartu {tampilanStatus(status.status).nada}" aria-labelledby="judul-keputusan" aria-live="polite">
    <p class="tanya" id="judul-keputusan">Apakah ikan siap panen?</p>
    <LencanaStatus status={status.status} besar />
    <p class="alasan">{status.alasan} {status.tindakan}</p>
    {#if status.bobot_g !== null}
        <div class="kemajuan" role="progressbar" aria-label="Bobot menuju target" aria-valuemin="0" aria-valuemax="100" aria-valuenow={Math.round(persen)}>
            <i style={`transform:scaleX(${persen / 100})`}></i>
        </div>
        <p class="ket"><span>{angka(status.bobot_g)} g</span><span>Target {angka(status.target_g)} g</span></p>
    {/if}
    {#if rayakan}<p class="selamat" role="status">🎉 Selamat! Ikan di kolam ini sudah mencapai target.</p>{/if}
    <button type="button" class="btn pri" onclick={onaksi}>{unggahan && status.jenis_tindakan === 'timbang' ? 'Unggah data timbang' : TOMBOL[status.jenis_tindakan]}</button>
</section>

<style>
    .kartu { background: var(--card); border: 1px solid var(--line); border-top: 6px solid var(--line2); border-radius: var(--r); padding: 20px; box-shadow: var(--sh); }
    .baik { border-top-color: var(--ok); }
    .hampir { border-top-color: #0759b5; }
    .periksa { border-top-color: #c27b12; }
    .tanya { color: var(--muted); font-weight: 600; margin-bottom: 8px; }
    .alasan { font-size: 18px; line-height: 1.45; margin: 12px 0 16px; max-width: 60ch; }
    .kemajuan { height: 12px; border-radius: 99px; background: #e3e9f5; overflow: hidden; }
    .kemajuan i { display: block; height: 100%; border-radius: inherit; background: var(--green); transform-origin: left; transition: transform 0.8s ease-out; }
    .baik .kemajuan i { background: var(--ok); }
    .ket { display: flex; justify-content: space-between; font-size: 14px; font-weight: 600; color: var(--text2); margin: 6px 0 16px; }
    .selamat { background: var(--ok-bg); color: #0f5c37; font-weight: 700; padding: 10px 14px; border-radius: var(--r3); margin-bottom: 14px; }
    .btn { min-height: 48px; font-size: 16px; }
    @media (max-width: 520px) { .btn { width: 100%; } }
    @media (prefers-reduced-motion: reduce) { .kemajuan i { transition: none; } }
</style>
