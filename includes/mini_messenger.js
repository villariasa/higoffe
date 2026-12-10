(function () {
    let loaded = false;

    function openPanel() {
        const pill = document.getElementById('mini-messenger-pill');
        const panel = document.getElementById('mini-messenger-panel');
        const body = document.getElementById('mini-messenger-body');
        if (!pill || !panel || !body) return;

        pill.classList.add('hidden');
        panel.classList.remove('hidden');
        panel.classList.add('flex');

        if (!loaded) {
            fetch('/chat/list_fragment.php', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.text(); })
                .then(function (html) {
                    body.innerHTML = html;
                    // Execute inline filter script inside the fragment
                    body.querySelectorAll('script').forEach(function (s) {
                        const ns = document.createElement('script');
                        ns.textContent = s.textContent;
                        s.replaceWith(ns);
                    });
                    loaded = true;
                })
                .catch(function () {
                    body.innerHTML = '<p class="p-4 text-center text-xs text-muted">Could not load messages.</p>';
                });
        }
    }

    function closePanel() {
        const pill = document.getElementById('mini-messenger-pill');
        const panel = document.getElementById('mini-messenger-panel');
        if (!pill || !panel) return;
        panel.classList.add('hidden');
        panel.classList.remove('flex');
        pill.classList.remove('hidden');
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#mini-messenger-pill')) {
            openPanel();
        } else if (e.target.closest('#mini-messenger-close')) {
            closePanel();
        }
    });

    document.addEventListener('turbo:load', function () {
        loaded = false;
    });
})();
