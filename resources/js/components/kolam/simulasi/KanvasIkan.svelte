<script lang="ts">
    import { onMount } from 'svelte';
    import type { Ikan } from './tipe';

    let { ikan, bobotAwal, cepat, onpilih }: {
        ikan: Ikan[];
        bobotAwal: number;
        /** 0 saat simulasi dijeda, makin besar makin lincah. */
        cepat: number;
        onpilih: (ikan: Ikan | null) => void;
    } = $props();

    const JEDA_BINGKAI_MS = 1000 / 30;
    let kanvas: HTMLCanvasElement;
    let posisi: Array<{ x: number; y: number; ikan: Ikan }> = [];

    function acak(indeks: number, garam: number): number {
        const nilai = Math.sin((indeks + 1) * 12.9898 + garam * 78.233) * 43758.5453;

        return nilai - Math.floor(nilai);
    }

    function gambar(waktu: number): void {
        const konteks = kanvas.getContext('2d');
        const lebar = kanvas.clientWidth;
        const tinggi = kanvas.clientHeight;
        if (!konteks || lebar === 0) return;

        const rasio = Math.min(window.devicePixelRatio || 1, 2);
        if (kanvas.width !== Math.round(lebar * rasio) || kanvas.height !== Math.round(tinggi * rasio)) {
            kanvas.width = Math.round(lebar * rasio);
            kanvas.height = Math.round(tinggi * rasio);
        }
        konteks.setTransform(rasio, 0, 0, rasio, 0, 0);
        konteks.clearRect(0, 0, lebar, tinggi);
        konteks.fillStyle = '#9bc9f5';
        konteks.strokeStyle = '#0b1b2d';

        const rx = lebar * 0.44;
        const ry = tinggi * 0.4;
        const laju = cepat > 0 ? 0.0011 + cepat * 0.00035 : 0.00035;

        posisi = ikan.map((satu) => {
            const fase = acak(satu.id, 1) * Math.PI * 2;
            const sudut = acak(satu.id, 2) * Math.PI * 2;
            const jarak = Math.sqrt(acak(satu.id, 6)) * 0.9;
            const x = lebar / 2 + Math.cos(sudut) * rx * jarak + Math.sin(waktu * laju + fase) * rx * (0.07 + acak(satu.id, 7) * 0.08);
            const y = tinggi / 2 + Math.sin(sudut) * ry * jarak + Math.cos(waktu * laju * 0.73 + fase * 1.7) * ry * (0.05 + acak(satu.id, 8) * 0.08);
            const u = 4.2 * Math.min(2.4, Math.max(0.55, Math.sqrt(satu.bobot_g / Math.max(0.0001, bobotAwal))));
            const ekor = Math.sin(waktu * 0.012 + fase) * u * 0.2;

            konteks.save();
            konteks.translate(x, y);
            konteks.scale(Math.cos(waktu * laju + fase) >= 0 ? 1 : -1, 1);
            konteks.lineWidth = Math.max(0.9, u * 0.16);
            konteks.beginPath();
            konteks.moveTo(-u * 1.2, 0);
            konteks.lineTo(-u * 1.95, -u * 0.7 + ekor);
            konteks.lineTo(-u * 1.95, u * 0.7 - ekor);
            konteks.closePath();
            konteks.moveTo(u * 1.35, 0);
            konteks.ellipse(0, 0, u * 1.35, u * 0.58, 0, 0, Math.PI * 2);
            konteks.moveTo(-u * 0.2, -u * 0.5);
            konteks.quadraticCurveTo(u * 0.3, -u * 1.16, u * 0.9, -u * 0.45);
            konteks.fill();
            konteks.stroke();
            konteks.restore();

            return { x, y, ikan: satu };
        });
    }

    onMount(() => {
        const diam = window.matchMedia('(prefers-reduced-motion: reduce)');
        let bingkai = 0;
        let terakhir = 0;
        let terlihat = false;

        const putar = (waktu: number): void => {
            bingkai = requestAnimationFrame(putar);
            if (waktu - terakhir < JEDA_BINGKAI_MS - 1) return;
            terakhir = waktu;
            gambar(waktu);
        };
        const atur = (): void => {
            cancelAnimationFrame(bingkai);
            bingkai = 0;
            if (!terlihat || document.hidden) return;
            if (diam.matches) gambar(0);
            else bingkai = requestAnimationFrame(putar);
        };
        const pengamat = new IntersectionObserver(([masuk]) => {
            terlihat = masuk.isIntersecting;
            atur();
        });

        pengamat.observe(kanvas);
        document.addEventListener('visibilitychange', atur);
        diam.addEventListener('change', atur);

        return () => {
            cancelAnimationFrame(bingkai);
            pengamat.disconnect();
            document.removeEventListener('visibilitychange', atur);
            diam.removeEventListener('change', atur);
        };
    });

    // Gerak dikurangi: gambar ulang hanya saat datanya berubah.
    $effect(() => {
        if (ikan && window.matchMedia('(prefers-reduced-motion: reduce)').matches) gambar(0);
    });

    function pilih(event: MouseEvent): void {
        const kotak = kanvas.getBoundingClientRect();
        const jarak = (p: { x: number; y: number }): number => Math.hypot(p.x - event.clientX + kotak.left, p.y - event.clientY + kotak.top);
        const dekat = posisi.reduce<(typeof posisi)[number] | null>((a, b) => (a === null || jarak(b) < jarak(a) ? b : a), null);

        onpilih(dekat && jarak(dekat) < 22 ? dekat.ikan : null);
    }
</script>

<canvas bind:this={kanvas} class="pond-fish-canvas" aria-hidden="true" onclick={pilih}></canvas>
