/* MS Barbearia: account screens (sign in / sign up, forgot password, new password).
   Turns the barber poles in the background, validates inline and shows the
   button states. On the sign in / sign up screen it also slides between the
   two panels without reloading and submits with fetch, so the button can show
   sending → done (or shake on error). Forms marked data-plain post normally
   after the checks. Without this script every form still posts as usual. */
(() => {
  const root = document.querySelector('[data-auth]');
  if (!root) return;

  const $ = (s, el = root) => el.querySelector(s);
  const $$ = (s, el = root) => Array.from(el.querySelectorAll(s));
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  const finePointer = window.matchMedia('(pointer: fine)').matches;

  const card = $('[data-card]');
  const viewport = $('[data-viewport]'); // only on the sign in / sign up screen
  const status = $('[data-status]');
  const panels = { login: $('[data-panel="login"]'), cadastro: $('[data-panel="cadastro"]') };
  const titles = { login: 'Entrar | MS Barbearia', cadastro: 'Criar conta | MS Barbearia' };

  let mode = root.dataset.mode === 'cadastro' ? 'cadastro' : 'login';
  let busy = false;

  const activePanel = () => (viewport ? panels[mode] : card);
  const panelOf = (el) => el.closest('[data-panel]') || card;
  const firstField = (panel) => panel.querySelector('.float__input');
  const errorBox = (panel) => panel.querySelector('.auth2__alert:not(.auth2__alert--ok)');

  // brings the card back into view when a message shows up above the fold
  const showCard = () => {
    const r = card.getBoundingClientRect();
    if (r.top < 70 || r.top > window.innerHeight * 0.6) {
      card.scrollIntoView({ behavior: reduce.matches ? 'auto' : 'smooth', block: 'start' });
    }
  };

  /* ---------- barber poles: turn slowly, speed up as the person acts ---------- */
  const turns = $$('.pole__turn');
  const pole = { speed: 1, target: 1, offset: 0, last: 0 };
  const POLE_BASE = 29; // px per second at rest, about one turn every 9 s
  const mod = (n, m) => ((n % m) + m) % m;
  const spinPoles = (now) => {
    const dt = Math.min(0.05, (now - pole.last) / 1000 || 0);
    pole.last = now;
    pole.speed += (pole.target - pole.speed) * Math.min(1, dt * 2.6);
    pole.offset += pole.speed * POLE_BASE * dt;
    turns.forEach((t, i) => {
      const period = t.offsetWidth - t.parentElement.offsetWidth;
      if (period <= 0) return;
      // the far pole turns the other way, a bit slower
      const x = i === 0 ? mod(pole.offset * 0.6, period) - period : -mod(pole.offset, period);
      t.style.transform = `translate3d(${x.toFixed(2)}px, 0, 0)`;
    });
    requestAnimationFrame(spinPoles);
  };
  if (turns.length && !reduce.matches) {
    root.classList.add('js-poles');
    requestAnimationFrame(spinPoles);
  }
  const nudge = (v) => { pole.speed = Math.min(pole.speed + v, 16); };
  const poleState = (state) => {
    if (state === 'sending') pole.target = 9;
    else if (state === 'done') { pole.speed = 26; pole.target = 6; }
    else if (state === 'error') { pole.speed = -6; pole.target = 1; }
    else pole.target = 1;
  };

  /* ---------- panel height + switching (sign in / sign up only) ---------- */
  const fit = () => {
    if (viewport) viewport.style.height = `${panels[mode].offsetHeight}px`;
  };

  const setMode = (next) => {
    if (!viewport || next === mode || busy) return;
    mode = next;
    root.dataset.mode = mode;
    $$('.auth2__switch [role="tab"]').forEach((tab) => {
      const on = tab.dataset.go === mode;
      tab.setAttribute('aria-selected', String(on));
      tab.tabIndex = on ? 0 : -1;
    });
    Object.entries(panels).forEach(([key, panel]) => {
      const on = key === mode;
      panel.inert = !on;
      if (on) panel.removeAttribute('aria-hidden');
      else panel.setAttribute('aria-hidden', 'true');
    });
    fit();
    try { history.replaceState(null, '', mode === 'login' ? 'login.php' : 'cadastro.php'); } catch (e) { /* file:// */ }
    document.title = titles[mode];
    if (finePointer) setTimeout(() => firstField(panels[mode])?.focus({ preventScroll: true }), reduce.matches ? 0 : 420);
  };

  if (viewport) {
    const prevTransition = viewport.style.transition;
    viewport.style.transition = 'none';
    fit();
    void viewport.offsetHeight;
    viewport.style.transition = prevTransition;
    if ('ResizeObserver' in window) {
      const ro = new ResizeObserver(fit);
      Object.values(panels).forEach((p) => ro.observe(p));
    }
    window.addEventListener('resize', fit);

    $$('[data-go]').forEach((link) => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        setMode(link.dataset.go);
      });
    });
    $('.auth2__switch').addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      setMode(mode === 'login' ? 'cadastro' : 'login');
      $(`#tab-${mode}`).focus();
    });
    $$('.auth2__switch [role="tab"]').forEach((tab) => { tab.tabIndex = tab.dataset.go === mode ? 0 : -1; });
  }

  /* ---------- fields ---------- */
  const fieldOf = (input) => input.closest('.float');
  const msgOf = (input) => document.getElementById(`${input.id}-msg`);

  const showFieldError = (input, text) => {
    fieldOf(input).classList.toggle('is-invalid', Boolean(text));
    if (text) input.setAttribute('aria-invalid', 'true');
    else input.removeAttribute('aria-invalid');
    msgOf(input).textContent = text;
  };

  const tel = $('#cad-telefone');
  const nameInput = $('#cad-nome');
  const pass1 = $('[data-pass="new"]');
  const pass2 = $('[data-pass="repeat"]');

  const checkPasswords = () => {
    if (!pass1 || !pass2) return false;
    const len = pass1.value.length >= 8;
    const match = len && pass1.value === pass2.value;
    $('[data-check="len"]')?.classList.toggle('is-ok', len);
    $('[data-check="match"]')?.classList.toggle('is-ok', match);
    return match;
  };

  const problem = (input) => {
    input.setCustomValidity('');
    if (input === tel && input.value.trim() !== '') {
      const digits = input.value.replace(/\D/g, '').length;
      const ok = input.value.trim().startsWith('+') ? /^\+[0-9()\-\s]{7,19}$/.test(input.value.trim()) : digits >= 10 && digits <= 11;
      if (!ok) input.setCustomValidity('Confira o WhatsApp com DDD, tipo (31) 99999-9999.');
    }
    if (pass1 && input === pass2 && input.value !== '' && input.value !== pass1.value) input.setCustomValidity('As senhas não estão iguais.');
    if (input === pass1 && input.value !== '' && input.value.length < 8) input.setCustomValidity('Use pelo menos 8 caracteres.');
    const v = input.validity;
    if (v.valueMissing) {
      if (input.dataset.kind === 'pass') return input === pass2 ? 'Repita a senha.' : 'Digite sua senha.';
      if (input.type === 'email') return 'Digite seu e-mail.';
      if (input === tel) return 'Digite seu WhatsApp com DDD.';
      if (input === nameInput) return 'Digite seu nome.';
      return 'Preencha este campo.';
    }
    if (v.typeMismatch) return 'Confira o e-mail: algo como nome@email.com.';
    if (v.tooShort) return 'Use pelo menos 8 caracteres.';
    if (v.customError) return input.validationMessage;
    return '';
  };

  const validate = (form) => {
    let firstBad = null;
    $$('.float__input', form).forEach((input) => {
      const text = problem(input);
      showFieldError(input, text);
      if (text && !firstBad) firstBad = input;
    });
    return firstBad;
  };

  $$('.float__input').forEach((input) => {
    input.addEventListener('blur', () => {
      // a field the person already touched gets checked as they leave it
      if (input.value !== '' && panelOf(input) === activePanel()) {
        const text = problem(input);
        showFieldError(input, text);
        fieldOf(input).classList.toggle('is-valid', !text);
      }
    });
    input.addEventListener('input', () => {
      if (fieldOf(input).classList.contains('is-invalid')) showFieldError(input, '');
      fieldOf(input).classList.remove('is-valid');
      const alert = errorBox(panelOf(input));
      if (alert && !alert.hidden) alert.hidden = true;
      nudge(0.8);
    });
  });

  // phone mask: (31) 99999-9999, unless an international number starting with +
  tel?.addEventListener('input', () => {
    if (tel.value.trim().startsWith('+')) return;
    const d = tel.value.replace(/\D/g, '').slice(0, 11);
    let out = d;
    if (d.length > 2) out = `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length > 6) out = `(${d.slice(0, 2)}) ${d.slice(2, d.length - 4)}-${d.slice(-4)}`;
    tel.value = out;
  });

  [pass1, pass2].forEach((input) => input?.addEventListener('input', checkPasswords));

  // show / hide password
  $$('[data-peek]').forEach((btn) => {
    const input = document.getElementById(btn.dataset.peek);
    btn.addEventListener('mousedown', (e) => e.preventDefault()); // keep the focus in the field
    btn.addEventListener('click', () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(show));
      btn.setAttribute('aria-label', show ? 'Ocultar senha' : 'Mostrar senha');
      btn.querySelector('i').className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
    });
  });

  /* ---------- submit: loading → done, or shake ---------- */
  const shake = () => {
    card.classList.remove('is-shake');
    void card.offsetWidth;
    card.classList.add('is-shake');
  };
  card.addEventListener('animationend', (e) => { if (e.animationName.startsWith('auth')) card.classList.remove('is-shake'); });

  const setButton = (form, state) => {
    const btn = $('.auth2__submit', form);
    btn.classList.toggle('is-loading', state === 'loading');
    btn.classList.toggle('is-done', state === 'done');
    btn.setAttribute('aria-disabled', String(state !== ''));
    btn.toggleAttribute('aria-busy', state === 'loading');
    if (state === 'loading') poleState('sending');
  };

  const showAlert = (panel, text) => {
    const alert = errorBox(panel);
    alert.hidden = false;
    alert.textContent = text;
  };

  const fail = (form, text, focusInput) => {
    busy = false;
    setButton(form, '');
    poleState('error');
    if (text) {
      showAlert(panelOf(form), text);
      showCard();
    }
    if (status) status.textContent = text || 'Confira os campos destacados.';
    shake();
    if (focusInput) {
      setTimeout(() => {
        focusInput.focus({ preventScroll: true });
        if (focusInput.dataset.kind === 'pass') focusInput.select();
      }, text ? 650 : 0);
    }
  };

  const succeed = (form, url) => {
    setButton(form, 'done');
    poleState('done');
    if (status) status.textContent = form.dataset.form === 'login' ? 'Pronto. Abrindo sua agenda.' : 'Conta criada. Abrindo sua agenda.';
    setTimeout(() => window.location.assign(url), reduce.matches ? 450 : 900);
  };

  // forgot password / new password: check, show the button state, then post as usual
  $$('form[data-plain]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (busy) { e.preventDefault(); return; }
      const bad = validate(form);
      if (bad) {
        e.preventDefault();
        fail(form, '', bad);
        return;
      }
      busy = true;
      setButton(form, 'loading');
      if (status) status.textContent = 'Enviando…';
    });
  });
  // coming back with the browser's back button must not leave the button stuck
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    busy = false;
    $$('form[data-plain]').forEach((form) => setButton(form, ''));
    poleState('');
  });

  const handlerPages = ['login.php', 'cadastro.php', 'processa_login.php', 'processa_cadastro.php'];

  $$('form[data-form]').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (busy) return;
      const panel = panelOf(form);
      errorBox(panel).hidden = true;
      const bad = validate(form);
      if (bad) {
        fail(form, '', bad);
        return;
      }
      if (!window.fetch) {
        form.submit();
        return;
      }
      busy = true;
      document.activeElement?.blur?.();
      setButton(form, 'loading');
      if (status) status.textContent = form.dataset.form === 'login' ? 'Entrando…' : 'Criando sua conta…';
      const started = performance.now();
      let result;
      try {
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
        const url = new URL(res.url, window.location.href);
        const page = url.pathname.split('/').pop();
        if (res.ok && !handlerPages.includes(page)) result = { ok: true, url: url.href };
        else if (res.status === 403) result = { text: 'A página ficou aberta muito tempo. Atualize e tente de novo.' };
        else result = { text: url.searchParams.get('erro') || 'Não conseguimos enviar agora. Tente de novo em instantes.' };
      } catch (err) {
        result = { text: 'Sem conexão. Confira a internet e tente de novo.' };
      }
      const wait = Math.max(0, 650 - (performance.now() - started));
      setTimeout(() => {
        if (result.ok) succeed(form, result.url);
        else {
          const target = form.dataset.form === 'login' ? $('#login-senha') : /e-mail/i.test(result.text) ? $('#cad-email') : firstField(form);
          fail(form, result.text, target);
        }
      }, wait);
    });
  });

  /* ---------- first paint ---------- */
  const serverAlert = activePanel().querySelector('.auth2__alert:not([hidden]):not(.auth2__alert--ok)');
  setTimeout(() => {
    if (serverAlert) shake();
    else if (finePointer && !document.activeElement?.closest?.('input, a, button')) {
      firstField(activePanel())?.focus({ preventScroll: true });
    }
  }, reduce.matches ? 100 : 900);
})();
