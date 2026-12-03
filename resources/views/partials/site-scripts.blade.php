{{-- Scroll reveal for the public pages. Content stays visible without JS, with
     prefers-reduced-motion (CSS) and if the observer never fires (failsafe). --}}
<script>
(function () {
    var els = document.querySelectorAll('.reveal');
    var show = function (el) { el.classList.add('in'); };
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        els.forEach(show);
        return;
    }
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { show(e.target); io.unobserve(e.target); } });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });
    els.forEach(function (el) { io.observe(el); });
    window.addEventListener('load', function () {
        setTimeout(function () {
            els.forEach(function (el) { if (el.getBoundingClientRect().top < window.innerHeight) show(el); });
        }, 1200);
    });
})();
</script>
