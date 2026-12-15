(function () {
    var ready = function (fn) {
        document.readyState !== 'loading' ? fn() : document.addEventListener('DOMContentLoaded', fn);
    };

    ready(function () {
        // mobile sidebar
        var side = document.getElementById('sidebar');
        var over = document.getElementById('sidebarOverlay');
        var btn = document.getElementById('menuToggle');
        function flip() { side.classList.toggle('show'); over.classList.toggle('show'); }
        if (btn && side && over) { btn.addEventListener('click', flip); over.addEventListener('click', flip); }

        // slim progress bar when moving between pages
        var bar = document.createElement('div');
        bar.id = 'navbar-progress';
        document.body.appendChild(bar);
        document.addEventListener('click', function (e) {
            var a = e.target.closest('a[href]');
            if (!a || a.target === '_blank' || a.hash || /^(javascript|mailto|tel)/.test(a.getAttribute('href'))) return;
            if (e.metaKey || e.ctrlKey || e.shiftKey) return;
            bar.style.opacity = 1; bar.style.width = '72%';
        });
        window.addEventListener('pageshow', function () { bar.style.width = '0'; });

        // table rows slide in one after another
        document.querySelectorAll('.main-content tbody').forEach(function (tb) {
            Array.prototype.slice.call(tb.rows, 0, 40).forEach(function (tr, i) {
                tr.style.setProperty('--r', i);
                tr.classList.add('row-in');
            });
        });

        // number count-up
        document.querySelectorAll('[data-count]').forEach(function (el) {
            var end = parseFloat(el.dataset.count) || 0;
            var dec = parseInt(el.dataset.decimals || '0', 10);
            var pre = el.dataset.prefix || '';
            var t0 = null, dur = 1100;
            function fmt(v) {
                return pre + v.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
            }
            function tick(ts) {
                if (t0 === null) t0 = ts;
                var p = Math.min((ts - t0) / dur, 1);
                el.textContent = fmt(end * (1 - Math.pow(1 - p, 3)));
                if (p < 1) requestAnimationFrame(tick);
            }
            el.textContent = fmt(0);
            requestAnimationFrame(tick);
        });

        // button ripple
        document.addEventListener('click', function (e) {
            var b = e.target.closest('.btn, [class*="-gradient"], .btn-login');
            if (!b) return;
            var r = b.getBoundingClientRect();
            var s = Math.max(r.width, r.height);
            var dot = document.createElement('span');
            dot.className = 'ripple';
            dot.style.cssText = 'width:' + s + 'px;height:' + s + 'px;left:' + (e.clientX - r.left - s / 2) + 'px;top:' + (e.clientY - r.top - s / 2) + 'px';
            if (getComputedStyle(b).position === 'static') b.style.position = 'relative';
            b.style.overflow = 'hidden';
            b.appendChild(dot);
            setTimeout(function () { dot.remove(); }, 600);
        });

        // auto-dismiss success alerts
        document.querySelectorAll('.custom-alert.alert-success').forEach(function (a) {
            setTimeout(function () {
                a.style.transition = 'opacity .5s, transform .5s';
                a.style.opacity = 0; a.style.transform = 'translateY(-8px)';
                setTimeout(function () { a.remove(); }, 520);
            }, 5000);
        });
    });
})();
