/* Cadre commun des maquettes : en-tête, pied de page, icônes. body data-page="..." */
(function () {
  const page = document.body.dataset.page || '';
  const nav = [['services', 'Services'], ['tarifs', 'Tarifs'], ['a-propos', 'Qui sommes-nous'], ['suivi', 'Suivre un devis'], ['contact', 'Contact']];
  const i = n => `<i data-lucide="${n}" aria-hidden="true"></i>`;

  document.body.insertAdjacentHTML('afterbegin', `
<header class="top"><div class="w">
  <a class="brand" href="index.html"><img src="../../../public/images/logo.webp" alt=""> <span>Duo <b>Import</b> MDG</span></a>
  <nav class="nav" aria-label="Principale">${nav.map(([u, t]) => `<a href="${u}.html"${page === u ? ' aria-current="page"' : ''}>${t}</a>`).join('')}<a class="only-menu" href="commande.html">Passer commande</a><a class="only-menu" href="${document.body.dataset.auth ? 'mes-devis.html' : 'connexion.html'}">${document.body.dataset.auth ? 'Mon compte' : 'Connexion'}</a></nav>
  <div class="acts">
    <a class="btn sm login${document.body.dataset.auth ? '' : ' icon'}" aria-label="Mon compte" href="${document.body.dataset.auth ? 'mes-devis.html' : 'connexion.html'}">${i('user')}${document.body.dataset.auth ? 'Hery' : ''}</a>
    <a class="btn sm order" href="commande.html">${i('shopping-bag')}Passer commande</a>
    <a class="btn sm primary" href="devis.html">${i('file-plus-2')}<span><span class="long">Demander un </span><span class="cap">devis</span></span></a>
    <button class="btn sm burger" aria-label="Menu" aria-expanded="false">${i('menu')}</button>
  </div>
</div></header>`);

  const end = document.body.dataset.end === 'no' ? '' : `
<section class="end"><div class="w"><div class="box">
  <div><h2>Vous avez un article en tête ?</h2><p class="muted">Devis sous 24 à 72 h. Les 2 premiers articles sont gratuits.</p>
  <div class="acts"><a class="btn primary lg" href="devis.html">Demander un devis ${i('arrow-right')}</a><a class="btn lg" href="#" style="background:transparent;color:#fff;border-color:rgba(255,255,255,.22)">${i('message-circle')}Écrire sur WhatsApp</a></div></div>
  <div data-art="pinroute"></div>
</div></div></section>`;

  document.body.insertAdjacentHTML('beforeend', end + `
<footer class="foot"><div class="w">
  <div><h3>Duo Import MDG</h3><p>Importation depuis la Chine pour les particuliers, revendeurs et entreprises à Madagascar. Depuis 2018.</p></div>
  <div><h3>Importer</h3><ul><li><a href="devis.html">Demander un devis</a></li><li><a href="commande.html">Passer commande</a></li><li><a href="tarifs.html">Tarifs et délais</a></li><li><a href="suivi.html">Suivre un devis</a></li></ul></div>
  <div><h3>La société</h3><ul><li><a href="services.html">Services</a></li><li><a href="a-propos.html">Qui sommes-nous</a></li><li><a href="contact.html">Contact</a></li><li><a href="connexion.html">Mon compte</a></li></ul></div>
  <div><h3>Nous joindre</h3><ul class="contact"><li>${i('map-pin')}<span>Adresse (réglages du site)</span></li><li>${i('phone')}<span>034 00 000 00</span></li><li>${i('mail')}<span>contact@exemple.mg</span></li><li>${i('clock')}<span>Horaires (réglages du site)</span></li></ul></div>
  <div class="legal">© 2026 Duo Import MDG · <a href="cgv.html">CGV</a> · <a href="cgv.html#confidentialite">Politique de confidentialité</a></div>
</div></footer>
<a class="wa" href="#" aria-label="WhatsApp">${i('message-circle')}</a>`);

  const top = document.querySelector('.top'), burger = document.querySelector('.burger');
  burger.addEventListener('click', () => burger.setAttribute('aria-expanded', top.classList.toggle('open')));
  // Illustration de tête de page selon la rubrique
  const art = { services: 'inspect', tarifs: 'scale', 'a-propos': 'story', contact: 'mail', devis: 'ask', commande: 'buy', suivi: 'pinroute', connexion: null, compte: 'account', cgv: 'quote' }[page];
  const head = document.querySelector('.head .w');
  if (head && !head.parentElement.classList.contains('split')) { const d = document.createElement('div'); d.append(...head.childNodes); head.append(d); }
  if (head && art && !head.querySelector('[data-art]')) head.insertAdjacentHTML('beforeend', `<div class="head-art" data-art="${art}"></div>`);
  if (window.lucide) lucide.createIcons();

  // En-tête : voile et ombre dès que la page défile
  const onScroll = () => top.classList.toggle('scrolled', scrollY > 8);
  addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // Barre de progression des formulaires
  const steps = [...document.querySelectorAll('.progress a')];
  if (steps.length) {
    const spy = () => { const cur = steps.reduce((k, a, n) => document.querySelector(a.hash).getBoundingClientRect().top < innerHeight * .5 ? n : k, 0); steps.forEach((a, n) => a.classList.toggle('on', n <= cur)); };
    addEventListener('scroll', spy, { passive: true }); spy();
  }

  const s = document.createElement('script');
  s.src = 'illus.js';
  s.onload = () => {
    // Apparition au défilement (le contenu reste visible sans JavaScript)
    const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { threshold: .12 });
    document.querySelectorAll('.sec .duo>*, .eyeline, .modes, .cats .tile, .voice, .sim, .end .box, .quotes blockquote, .chap, .lessons li, .ab-quotes figure, .sv-pic, .sv-custom .box, .tm').forEach((el, n) => {
      if (el.getBoundingClientRect().top < innerHeight) { el.classList.add('in'); return; }
      el.classList.add('rv'); el.style.transitionDelay = (n % 5) * 70 + 'ms'; io.observe(el);
    });
  };
  document.body.append(s);
})();
