(function () {
    var KEY = 'hostelms_theme';
    var root = document.documentElement;

    var theme = 'dark';
    try {
        var saved = localStorage.getItem(KEY);
        if (saved === 'light' || saved === 'dark') theme = saved;
    } catch (e) {}
    root.setAttribute('data-theme', theme);   // applied before paint = no flash

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ga-theme-toggle';
        btn.setAttribute('aria-label', 'Toggle light / dark mode');

        function render() {
            var isDark = root.getAttribute('data-theme') === 'dark';
            btn.innerHTML = '<i class="fa-solid ' + (isDark ? 'fa-sun' : 'fa-moon') + '"></i>';
            btn.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        }

        btn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem(KEY, next); } catch (e) {}
            render();
        });

        render();
        document.body.appendChild(btn);
    });
})();
