(() => {
  const $ = (s, el = document) => el.querySelector(s);
  const root = document.documentElement;

  /* theme */
  $('[data-theme-toggle]')?.addEventListener('click', () => {
    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
    root.dataset.theme = next;
    try { localStorage.setItem('ms-tema', next); } catch (e) { /* private mode */ }
  });

  /* mobile menu */
  const menuBtn = $('[data-menu-toggle]');
  const menu = $('#menu');
  menuBtn?.addEventListener('click', () => {
    const open = menu.classList.toggle('is-open');
    menuBtn.setAttribute('aria-expanded', String(open));
    menuBtn.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
  });

  const hour = (hhmm) => {
    const [h, m] = hhmm.split(':').map(Number);
    return m ? `${h}h${String(m).padStart(2, '0')}` : `${h}h`;
  };
  const dayLabel = (iso) => {
    const [y, m, d] = iso.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: '2-digit' });
  };

  /* home: free slots today (or the next day with any) */
  const today = $('[data-today]');
  if (today) {
    const list = $('.slots', today);
    const title = $('[data-today-title]', today);
    const when = $('[data-today-when]', today);
    const target = today.dataset.target;
    fetch('horarios.php?proximo=1', { headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : Promise.reject()))
      .then((info) => {
        if (!info.data || info.livres.length === 0) {
          title.textContent = 'Agenda cheia nos próximos dias';
          when.textContent = '';
          list.innerHTML = '<p class="muted">Chame no WhatsApp para ver um encaixe.</p>';
          return;
        }
        title.textContent = info.hoje ? 'Hoje ainda tem horário' : 'Próximos horários livres';
        when.textContent = info.hoje ? dayLabel(info.data) : dayLabel(info.data);
        // Only the next few: the full list lives on the booking page.
        const MAX = 6;
        list.innerHTML = info.livres
          .slice(0, MAX)
          .map((h, i) => `<a class="slot${i === 0 ? ' slot--first' : ''}" href="${target}" data-slot="${info.data} ${h}">${hour(h)}</a>`)
          .join('');
        const more = $('[data-today-more]', today);
        if (more) {
          const resto = info.livres.length - MAX;
          more.textContent = resto > 0 ? `Ver todos os ${info.livres.length} horários` : 'Ver outros dias';
          more.hidden = false;
        }
        window.msMotion?.slots(list);
      })
      .catch(() => {
        title.textContent = 'Horários';
        when.textContent = '';
        list.innerHTML = '<p class="muted">Não deu para carregar os horários agora. Veja na página de agendamento.</p>';
      });
    // Remember the chosen slot so the booking page can preselect it after sign in.
    list.addEventListener('click', (event) => {
      const a = event.target.closest('[data-slot]');
      if (!a) return;
      try { sessionStorage.setItem('ms-horario', a.dataset.slot); } catch (e) { /* ignore */ }
    });
  }

  /* booking: time buttons for the chosen date */
  const booking = $('[data-booking]');
  if (booking) {
    const dateInput = $('#data', booking);
    const box = $('[data-slots]', booking);
    let wanted = null;
    try {
      wanted = sessionStorage.getItem('ms-horario');
      sessionStorage.removeItem('ms-horario');
    } catch (e) { /* ignore */ }

    const load = async (preselect) => {
      const day = dateInput.value;
      const servico = booking.querySelector('input[name=servico]:checked')?.value || '';
      if (!day) {
        box.innerHTML = '<p class="muted">Escolha a data para ver os horários.</p>';
        return;
      }
      box.innerHTML = '<p class="muted">Consultando…</p>';
      try {
        const r = await fetch(`horarios.php?data=${encodeURIComponent(day)}&servico=${encodeURIComponent(servico)}`, { headers: { Accept: 'application/json' } });
        const info = await r.json();
        if (!r.ok || info.erro) {
          box.innerHTML = `<p class="muted">${info.erro || 'Não foi possível consultar os horários.'}</p>`;
          return;
        }
        const free = info.horarios.filter((h) => h.estado === 'livre');
        if (free.length === 0) {
          const closed = info.horarios.every((h) => h.estado === 'fechado');
          box.innerHTML = closed
            ? '<p class="muted">A barbearia não vai atender nesse dia. Escolha outra data.</p>'
            : '<p class="muted">Nenhum horário livre nesse dia para esse serviço. Tente outra data ou outro serviço.</p>';
          return;
        }
        box.innerHTML = `<div class="slots">${info.horarios
          .map((h, i) => {
            const off = h.estado !== 'livre';
            const id = `h${i}`;
            const label = off ? `${hour(h.horario)}, ${{ ocupado: 'ocupado', fechado: 'barbearia fechada' }[h.estado] || 'já passou'}` : hour(h.horario);
            return `<input class="slot-input" type="radio" name="horario" id="${id}" value="${h.horario}" ${off ? 'disabled' : ''} ${preselect === h.horario && !off ? 'checked' : ''} required>`
              + `<label class="slot${off ? ' is-off' : ''}" for="${id}" aria-label="${label}">${hour(h.horario)}</label>`;
          })
          .join('')}</div>`;
        window.msMotion?.slots(box);
      } catch (e) {
        box.innerHTML = '<p class="muted">Não foi possível consultar os horários.</p>';
      }
    };

    dateInput.addEventListener('change', () => load(null));
    // A longer service needs more free time in a row, so the times depend on the service.
    booking.querySelectorAll('input[name=servico]').forEach((radio) => {
      radio.addEventListener('change', () => {
        if (dateInput.value) load(booking.querySelector('input[name=horario]:checked')?.value || null);
      });
    });
    if (wanted) {
      const [day, time] = wanted.split(' ');
      if (day && time && day >= dateInput.min) {
        dateInput.value = day;
        load(time);
      }
    } else if (dateInput.value) {
      load(null);
    }
  }

  /* booking: total, coupon and paying with BarberCoins */
  const pay = $('[data-pay]');
  if (pay) {
    const form = pay.closest('form');
    const saldo = Number(pay.dataset.saldo || 0);
    const brl = (n) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const coinBox = pay.querySelector('[data-coin-pay]');
    const coinCheck = coinBox.querySelector('input');
    const coinCost = pay.querySelector('[data-coin-cost]');
    const couponInput = pay.querySelector('[name=cupom]');
    const couponBtn = pay.querySelector('[data-coupon-check]');
    const couponMsg = pay.querySelector('[data-coupon-msg]');
    const totalEl = pay.querySelector('[data-total]');
    let coupon = null;

    const chosen = () => form.querySelector('input[name=servico]:checked');
    const setMsg = (text, kind) => { couponMsg.textContent = text; couponMsg.className = 'pay__msg' + (kind ? ' is-' + kind : ''); };

    const paint = () => {
      const s = chosen();
      if (!s) { totalEl.textContent = '—'; coinBox.hidden = true; return; }
      const preco = Number(s.dataset.preco);
      const custo = Number(s.dataset.bcCusto || 0);
      coinBox.hidden = !custo;
      if (custo) {
        const falta = custo - saldo;
        coinCost.textContent = custo + ' BC' + (falta > 0 ? ' (faltam ' + falta + ')' : '');
        coinCheck.disabled = falta > 0;
        if (falta > 0) coinCheck.checked = false;
      } else {
        coinCheck.checked = false;
      }
      couponInput.disabled = coinCheck.checked;
      couponBtn.disabled = coinCheck.checked;
      if (coinCheck.checked) { totalEl.textContent = custo + ' BarberCoins'; return; }
      let desconto = 0;
      if (coupon) desconto = Math.min(preco, coupon.tipo === 'percentual' ? Math.round(preco * coupon.valor) / 100 : coupon.valor);
      totalEl.textContent = desconto > 0 ? brl(preco - desconto) + ' (−' + brl(desconto) + ')' : brl(preco);
    };

    form.addEventListener('change', (e) => {
      if (e.target.name === 'servico' && coupon) { coupon = null; setMsg('Serviço trocado: aplique o cupom de novo.', ''); }
      paint();
    });
    couponInput.addEventListener('input', () => { coupon = null; setMsg('', ''); paint(); });
    couponBtn.addEventListener('click', async () => {
      const s = chosen();
      const codigo = couponInput.value.trim();
      if (!s) { setMsg('Escolha o serviço primeiro.', 'err'); return; }
      if (!codigo) { setMsg('Digite o código do cupom.', 'err'); return; }
      couponBtn.disabled = true;
      setMsg('Checando…', '');
      try {
        const r = await fetch('cupom.php?escopo=servicos&valor=' + s.dataset.preco + '&codigo=' + encodeURIComponent(codigo), { headers: { Accept: 'application/json' } });
        const d = await r.json();
        coupon = d.ok ? { tipo: d.tipo, valor: Number(d.valor) } : null;
        setMsg(d.mensagem || '', d.ok ? 'ok' : 'err');
      } catch (err) {
        coupon = null;
        setMsg('Não foi possível checar o cupom.', 'err');
      } finally {
        couponBtn.disabled = false;
        paint();
      }
    });
    paint();
  }

  /* password show/hide */
  document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePassword);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(show));
      btn.textContent = show ? 'Ocultar' : 'Mostrar';
    });
  });
})();
