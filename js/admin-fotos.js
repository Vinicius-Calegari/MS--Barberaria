// Admin "Fotos e endereço": preview the chosen photo and shrink it in the
// browser (longest side 1800 px) so phone photos upload fast and fit the database.
(() => {
  'use strict';
  const MAX = 1800;
  const kb = (n) => (n / 1024 < 1024 ? Math.round(n / 1024) + ' KB' : (n / 1048576).toFixed(1) + ' MB');

  const load = (file) => new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => resolve({ img, url });
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode')); };
    img.src = url;
  });

  const toBlob = (canvas, type, q) => new Promise((resolve) => canvas.toBlob(resolve, type, q));

  async function shrink(file) {
    const { img, url } = await load(file);
    const scale = Math.min(1, MAX / Math.max(img.naturalWidth, img.naturalHeight));
    const w = Math.round(img.naturalWidth * scale);
    const h = Math.round(img.naturalHeight * scale);
    // Already small and light: keep the original file untouched.
    if (scale === 1 && file.size < 900 * 1024) return { file, url, w, h };
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; // PNGs with transparency get a white background
    ctx.fillRect(0, 0, w, h);
    ctx.drawImage(img, 0, 0, w, h);
    let blob = await toBlob(canvas, 'image/webp', 0.85);
    if (!blob || blob.type !== 'image/webp') blob = await toBlob(canvas, 'image/jpeg', 0.85);
    if (!blob) return { file, url, w, h };
    const ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
    const out = new File([blob], 'foto.' + ext, { type: blob.type });
    return { file: out.size < file.size ? out : file, url, w, h };
  }

  document.querySelectorAll('[data-photo-form]').forEach((form) => {
    const input = form.querySelector('input[type=file]');
    const msg = form.querySelector('[data-photo-msg]');
    const btn = form.querySelector('button[type=submit]');
    const preview = form.closest('.photo-card').querySelector('[data-preview]');
    const original = preview.src;

    input.addEventListener('change', async () => {
      const chosen = input.files && input.files[0];
      btn.disabled = true;
      if (!chosen) { preview.src = original; msg.textContent = ''; return; }
      msg.textContent = 'Preparando a foto…';
      try {
        const res = await shrink(chosen);
        if (res.file !== chosen) {
          const dt = new DataTransfer();
          dt.items.add(res.file);
          input.files = dt.files;
        }
        preview.src = res.url;
        if (res.w < 200 || res.h < 200) {
          msg.textContent = 'Essa foto é pequena demais (mínimo 200 × 200).';
          return;
        }
        msg.textContent = 'Pronta: ' + res.w + ' × ' + res.h + ', ' + kb(res.file.size) + '. Clique em "Salvar foto".';
        btn.disabled = false;
      } catch (err) {
        msg.textContent = 'Não consegui abrir essa foto. Use JPG, PNG ou WebP.';
      }
    });

    form.addEventListener('submit', () => {
      btn.disabled = true;
      msg.textContent = 'Enviando…';
    });
  });
})();
