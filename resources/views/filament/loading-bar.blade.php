{{-- पूरै panel: माथिको loading bar (Livewire request र page navigation) --}}
<div id="sp-progress" aria-hidden="true"><div class="sp-progress-bar"></div></div>
<script>
    (() => {
        if (window.__spProgress) return;
        window.__spProgress = true;
        const root = document.documentElement;
        let active = 0, timer = null;
        const start = () => {
            active++;
            if (timer || root.classList.contains('sp-loading')) return;
            timer = setTimeout(() => { timer = null; if (active > 0) root.classList.add('sp-loading'); }, 150);
        };
        const done = () => {
            active = Math.max(0, active - 1);
            if (active > 0) return;
            clearTimeout(timer); timer = null;
            root.classList.remove('sp-loading');
        };
        // Livewire का सबै request (version जुनसुकै भए पनि) — fetch मार्फत जान्छन्
        const origFetch = window.fetch;
        window.fetch = function (input, init) {
            const url = typeof input === 'string' ? input : (input && input.url) || '';
            const isLw = url.includes('livewire');
            if (isLw) start();
            const p = origFetch.apply(this, arguments);
            if (isLw) p.finally(done);
            return p;
        };
        // SPA page navigation
        document.addEventListener('livewire:navigate', start);
        document.addEventListener('livewire:navigated', () => { active = 1; done(); });
    })();
</script>
