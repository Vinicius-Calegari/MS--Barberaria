/* MS Barbearia: page motion (GSAP + ScrollTrigger + SplitText, self-hosted in js/vendor).
   One orchestrated entrance per page, quiet reveals on scroll, and small answers to
   the user's own actions. Nothing here changes layout or colour: only transform and
   opacity. With prefers-reduced-motion, or if GSAP fails to load, every element is
   simply shown as it is. */
(() => {
  const root = document.documentElement;
  const show = () => root.classList.remove('motion');
  window.msMotion = { slots() {} };

  if (!window.gsap || !window.ScrollTrigger || document.querySelector('[data-auth]')) { show(); return; }
  window.__msMotionReady = true;

  const { gsap, ScrollTrigger, SplitText } = window;
  gsap.registerPlugin(ScrollTrigger);
  if (SplitText) gsap.registerPlugin(SplitText);
  gsap.defaults({ ease: 'power3.out', duration: 0.8 });

  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const mm = gsap.matchMedia();

  mm.add({ motion: '(prefers-reduced-motion: no-preference)', reduce: '(prefers-reduced-motion: reduce)' }, (ctx) => {
    if (ctx.conditions.reduce) { show(); return undefined; }

    /* ---------- entrance (one per page) ---------- */
    const hero = $('.hero');
    const head = $('.page__head');
    const intro = gsap.timeline({ defaults: { ease: 'power4.out' } });
    let split = null;

    if (hero) {
      const title = $('h1', hero);
      const imgs = $$('.mosaic img', hero);
      const after = [$('.hero__lead', hero), $('.today', hero), $('.hero__cta', hero)].filter(Boolean);
      gsap.set([title, ...after, ...imgs], { autoAlpha: 1 });
      show();

      if (SplitText && title) {
        split = SplitText.create(title, { type: 'lines', mask: 'lines', linesClass: 'split-line' });
        intro.from(split.lines, { yPercent: 105, duration: 1.05, stagger: 0.09 }, 0);
      } else if (title) {
        intro.from(title, { y: 28, autoAlpha: 0, duration: 0.9 }, 0);
      }
      intro.from(after, { y: 22, autoAlpha: 0, duration: 0.8, stagger: 0.1 }, 0.35);
      if (imgs.length) {
        intro.fromTo(imgs,
          { clipPath: 'inset(100% 0% 0% 0% round 14px)', scale: 1.12 },
          { clipPath: 'inset(0% 0% 0% 0% round 14px)', scale: 1, duration: 1.25, stagger: 0.12, ease: 'expo.out', clearProps: 'clipPath,transform' },
          0.15);
      }
    } else if (head) {
      const parts = [head, ...$$('.coins-hero > :not(.page__head)')];
      gsap.set(parts, { autoAlpha: 1 });
      show();
      intro.from(parts, { y: 24, autoAlpha: 0, duration: 0.9, stagger: 0.12 });
      const first = $$('main .panel, main .alert, .store-filters, .coins-how li').slice(0, 6);
      if (first.length) intro.from(first, { y: 26, autoAlpha: 0, duration: 0.8, stagger: 0.07, clearProps: 'transform,opacity,visibility' }, 0.2);
    } else {
      show();
    }

    /* ---------- scroll reveals ---------- */
    const reveal = (targets, opts = {}) => {
      const list = typeof targets === 'string' ? $$(targets) : targets;
      if (!list.length) return;
      gsap.set(list, { autoAlpha: 0, y: opts.y ?? 26 });
      ScrollTrigger.batch(list, {
        start: 'top 88%',
        once: true,
        onEnter: (batch) => gsap.to(batch, { autoAlpha: 1, y: 0, duration: 0.75, stagger: opts.stagger ?? 0.08, overwrite: true, clearProps: 'transform' }),
      });
    };

    reveal($$('.section__head').filter((el) => !el.querySelector('.page__head')));
    reveal('.service', { y: 18, stagger: 0.06 });
    reveal('.coins-band, .store-teaser');
    reveal('.contact > *', { stagger: 0.1 });
    reveal('.map', { y: 18 });
    reveal('.shop .product', { stagger: 0.07 });
    reveal('.reward, .ledger li, .visits .visit', { y: 14, stagger: 0.05 });

    // the black rule over the service list draws in from the left, like a razor line
    const services = $('.services');
    if (services) {
      services.classList.add('services--draw');
      gsap.fromTo(services, { '--rule': 0 }, {
        '--rule': 1, duration: 1.1, ease: 'power2.inOut',
        scrollTrigger: { trigger: services, start: 'top 85%', once: true },
      });
    }

    // the BC coin flips when it comes into view, and again when it is touched
    $$('.coin, .coin-card__icon').forEach((coin) => {
      gsap.set(coin, { transformPerspective: 400 });
      gsap.from(coin, {
        rotationY: -540, scale: 0.6, duration: 1.4, ease: 'power3.out',
        scrollTrigger: { trigger: coin, start: 'top 90%', once: true },
      });
      const spin = () => { if (!gsap.isTweening(coin)) gsap.fromTo(coin, { rotationY: 0 }, { rotationY: 360, duration: 0.9, ease: 'power2.inOut' }); };
      (coin.closest('a, .coins-band, .coins-balance') || coin).addEventListener('pointerenter', spin);
    });

    // BarberCoins balance counts up to its value
    $$('.coins-balance strong, .coin-card strong').forEach((el) => {
      const text = el.textContent.trim();
      const match = text.match(/^(\d[\d.]*)/);
      if (!match) return;
      const target = Number(match[1].replace(/\./g, ''));
      if (!target) return;
      const rest = text.slice(match[1].length);
      const counter = { v: 0 };
      gsap.to(counter, {
        v: target, duration: 1.4, ease: 'power2.out', delay: 0.3,
        scrollTrigger: { trigger: el, start: 'top 92%', once: true },
        onUpdate: () => { el.textContent = Math.round(counter.v).toLocaleString('pt-BR') + rest; },
      });
    });

    // gentle depth on the hero photos while the page scrolls away (desktop only)
    const mosaic = hero && $('.mosaic', hero);
    if (mosaic && window.matchMedia('(min-width: 901px)').matches) {
      gsap.to(mosaic, {
        yPercent: -6, ease: 'none',
        scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: 0.6 },
      });
    }

    /* ---------- time slots (filled later by site.js) ---------- */
    window.msMotion.slots = (box) => {
      const items = $$('.slot', box);
      if (!items.length) return;
      gsap.from(items, { y: 10, autoAlpha: 0, scale: 0.92, duration: 0.45, stagger: { each: 0.035, from: 'start' }, ease: 'back.out(1.6)', clearProps: 'all' });
    };

    // layout settles after web fonts and lazy images: recalculate trigger positions once
    document.fonts?.ready.then(() => ScrollTrigger.refresh());
    window.addEventListener('load', () => ScrollTrigger.refresh(), { once: true });

    return () => { split?.revert(); window.msMotion.slots = () => {}; };
  });
})();
