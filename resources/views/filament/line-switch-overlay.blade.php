{{-- Layar tunggu saat pindah lini bisnis (dropdown lini di topbar atau halaman pilih lini): pindah lini memuat ulang
     dashboard lini tujuan, jadi tanpa ini layar terasa diam. Muncul begitu form berattribut data-line-switch dikirim,
     berwarna & berlogo lini tujuan (data-line-* pada form/option terpilih), hilang sendiri saat halaman baru terbuka. --}}
<style>
    .ls-overlay { position:fixed; inset:0; z-index:9999; display:none; place-items:center; background:var(--ls-color, #1F5C3A); color:#fff;
        opacity:0; transition:opacity .18s ease; }
    .ls-overlay.is-open { display:grid; }
    .ls-overlay.is-visible { opacity:1; }
    .ls-box { display:flex; flex-direction:column; align-items:center; gap:1.1rem; text-align:center; padding:1.5rem; }
    .ls-mark { display:grid; place-items:center; width:112px; height:112px; border-radius:50%; background:rgba(255,255,255,.12);
        box-shadow:0 0 0 1px rgba(255,255,255,.25); animation:ls-pulse 1.6s ease-in-out infinite; }
    .ls-mark > * { display:none; }
    .ls-overlay[data-theme=""] .ls-mark-degan, .ls-overlay[data-theme="tiadatara"] .ls-mark-tiadatara,
    .ls-overlay[data-theme="rubana"] .ls-mark-rubana { display:flex; }
    .ls-mark-degan { width:76px; height:76px; border-radius:50%; background:#fff; align-items:center; justify-content:center; }
    .ls-mark-degan img { height:56px; width:auto; }
    .ls-mark-tiadatara { flex-direction:column; align-items:center; line-height:.95; font-family:"Times New Roman", Times, Georgia, serif;
        font-weight:700; font-size:1.05rem; }
    .ls-mark-tiadatara small { font-size:.5em; letter-spacing:.08em; margin-bottom:2px; }
    .ls-mark-rubana { flex-direction:column; align-items:center; line-height:1; font-family:Georgia, "Times New Roman", serif; }
    .ls-mark-rubana b { font-style:italic; font-weight:800; font-size:1.55rem; }
    .ls-mark-rubana small { font-size:.6rem; font-weight:600; letter-spacing:.06em; margin-top:1px; }
    .ls-title { font-size:1.15rem; font-weight:700; margin:0; }
    .ls-sub { font-size:.875rem; opacity:.8; margin:-.6rem 0 0; }
    .ls-bar { width:180px; height:4px; border-radius:4px; background:rgba(255,255,255,.25); overflow:hidden; }
    .ls-bar span { display:block; width:40%; height:100%; border-radius:4px; background:#fff; animation:ls-slide 1.1s ease-in-out infinite; }
    @keyframes ls-slide { from { transform:translateX(-100%); } to { transform:translateX(250%); } }
    @keyframes ls-pulse { 50% { transform:scale(1.05); } }
    @media (prefers-reduced-motion: reduce) { .ls-mark, .ls-bar span { animation:none; } .ls-bar span { width:100%; } }
</style>
<div class="ls-overlay" id="line-switch-overlay" data-theme="" role="status" aria-live="polite" hidden>
    <div class="ls-box">
        <div class="ls-mark" aria-hidden="true">
            <span class="ls-mark-degan"><img src="{{ asset('images/website/logo-mark.png') }}" alt=""></span>
            <span class="ls-mark-tiadatara"><small>TOKO KOPI</small>TIADA TARA</span>
            <span class="ls-mark-rubana"><b>Rubana</b><small>Coffee &bull; Space</small></span>
        </div>
        <p class="ls-title">Membuka <span data-ls-name></span>&hellip;</p>
        <p class="ls-sub">Menyiapkan dashboard &amp; data lini ini</p>
        <div class="ls-bar"><span></span></div>
    </div>
</div>
<script>
    (() => {
        const overlay = document.getElementById('line-switch-overlay');
        const hide = () => { overlay.classList.remove('is-open', 'is-visible'); overlay.hidden = true; };

        // Fase capture: tetap jalan walau wire:submit (halaman pilih lini) memanggil preventDefault.
        document.addEventListener('submit', (event) => {
            const form = event.target.closest('[data-line-switch]');
            if (! form) return;
            const source = form.querySelector('select')?.selectedOptions[0] ?? form;
            overlay.dataset.theme = source.dataset.lineTheme ?? '';
            overlay.style.setProperty('--ls-color', source.dataset.lineColor);
            overlay.querySelector('[data-ls-name]').textContent = source.dataset.lineName;
            overlay.hidden = false;
            overlay.classList.add('is-open');
            requestAnimationFrame(() => overlay.classList.add('is-visible'));
        }, true);

        // Kembali lewat tombol Back (halaman dari bfcache) atau pilih lini gagal divalidasi: tutup lagi.
        window.addEventListener('pageshow', hide);
        document.addEventListener('livewire:init', () => {
            Livewire.hook('commit', ({ component, succeed, fail }) => {
                if (! component.el.querySelector('[data-line-switch]')) return; // abaikan widget/polling lain
                succeed(({ effects }) => { if (! effects?.redirect) hide(); });
                fail(hide);
            });
        });
    })();
</script>
