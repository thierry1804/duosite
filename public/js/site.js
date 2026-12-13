/* Comportements communs du front : menu, en-tête, apparition au défilement. */
(function () {
    const top = document.querySelector('.v3 .top');
    if (top) {
        const burger = top.querySelector('.burger');
        burger.addEventListener('click', () => burger.setAttribute('aria-expanded', top.classList.toggle('open')));
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && top.classList.contains('open')) burger.click();
        });
        const onScroll = () => top.classList.toggle('scrolled', scrollY > 8);
        addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // Le contenu reste visible sans JavaScript : la classe .rv n'est ajoutée qu'ici
    const io = new IntersectionObserver(entries => entries.forEach(e => {
        if (e.isIntersecting) {
            e.target.classList.add('in');
            io.unobserve(e.target);
        }
    }), { threshold: .12 });
    document.querySelectorAll('.v3 .sec .duo>*, .v3 .eyeline, .v3 .modes, .v3 .cats .tile, .v3 .sim, .v3 .end .box, .v3 .chap, .v3 .lessons li, .v3 .ab-quotes figure, .v3 .sv-pic, .v3 .sv-custom .box, .v3 .tm').forEach((el, n) => {
        if (el.getBoundingClientRect().top < innerHeight) {
            el.classList.add('in');
            return;
        }
        el.classList.add('rv');
        el.style.transitionDelay = (n % 5) * 70 + 'ms';
        io.observe(el);
    });
})();
