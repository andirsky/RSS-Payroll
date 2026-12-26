import Alpine from "alpinejs";

// Mode gelap dan menu samping. Kelas awalnya dipasang di <head> supaya halaman tidak berkedip saat dimuat.
const akar = document.documentElement;
const lebar = () => innerWidth >= 1280;

Alpine.store("tema", {
    gelap: akar.classList.contains("dark"),
    ganti() {
        this.gelap = !this.gelap;
        localStorage.setItem("theme", this.gelap ? "dark" : "light");
        akar.classList.toggle("dark", this.gelap);
    },
});

Alpine.store("sidebar", {
    terbuka: lebar() && localStorage.getItem("sidebarExpanded") !== "false",
    ponsel: false,
    disentuh: false,
    init() {
        addEventListener("resize", () => {
            this.ponsel = false;
            this.terbuka = lebar() && localStorage.getItem("sidebarExpanded") !== "false";
            this.terapkan();
        });
    },
    terapkan() {
        const buka = this.terbuka || this.ponsel || this.disentuh;
        akar.classList.toggle("menu-gerak", buka);
        akar.classList.toggle("sidebar-expanded", buka);
    },
    ganti() {
        if (lebar()) {
            this.terbuka = !this.terbuka;
            this.disentuh = false;
            localStorage.setItem("sidebarExpanded", this.terbuka);
        } else {
            this.ponsel = !this.ponsel;
        }
        this.terapkan();
    },
    tutup() {
        this.ponsel = false;
        this.terapkan();
    },
    sentuh(ya) {
        this.disentuh = ya && lebar() && !this.terbuka;
        this.terapkan();
    },
});

window.Alpine = Alpine;
Alpine.start();

// Cetakan selalu memakai mode terang.
addEventListener("beforeprint", () => akar.classList.remove("dark"));
addEventListener("afterprint", () => akar.classList.toggle("dark", Alpine.store("tema").gelap));

(() => {
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const angka = v => (v + '').replace(/\D/g, ''), rp = v => angka(v).replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+$)/g, '.');
  let kotor = false;

  const rapikan = r => $$('input.rp', r).forEach(i => { i.inputMode = 'numeric'; i.value = i.value === '' ? '' : rp(i.value); });
  rapikan(document);

  const buka = d => { d.showModal(); const f = $('[autofocus],input:not([type=hidden]),select,textarea', d); f && f.focus(); };
  const muat = async url => {
    const d = $('#muatan');
    d.innerHTML = '<header><h2>Memuat…</h2></header>';
    if (!d.open) d.showModal();
    try {
      const h = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!h.ok) throw 0;
      d.innerHTML = await h.text(); rapikan(d);
    } catch { d.innerHTML = '<header><h2>Data tidak bisa dibuka</h2><button class="btn" data-tutup>Tutup</button></header>'; }
  };

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-buka],[data-tutup],[data-muat],[data-cetak]');
    if (t) {
      if (t.dataset.buka) {
        const d = document.getElementById(t.dataset.buka);
        // isi formulir popup dari tombolnya, mis. data-isi='{"nama":"..."}'
        if (t.dataset.isi) {
          const v = JSON.parse(t.dataset.isi), f = $('form', d);
          if (v._url) f.action = v._url;
          for (const k in v) {
            $$(`[data-teks="${k}"]`, d).forEach(x => x.textContent = v[k]);
            [...f.elements].filter(x => x.name === k || x.name === k + '[]').forEach(x => {
              if (x.type === 'checkbox') x.checked = [].concat(v[k]).map(String).includes(x.value); else if (x.type !== 'file') x.value = v[k] ?? '';
            });
          }
          rapikan(d);
        }
        buka(d);
      } else if (t.dataset.muat) { e.preventDefault(); muat(t.dataset.muat); }
      else if ('cetak' in t.dataset) window.print();
      else t.closest('dialog').close();
      return;
    }
    if (e.target.tagName === 'DIALOG' && e.target.id === 'muatan') e.target.close();
  });

  document.addEventListener('input', e => {
    const i = e.target;
    if (i.matches('input.rp')) { const kanan = i.value.length - i.selectionStart; i.value = rp(i.value); const p = Math.max(0, i.value.length - kanan); i.setSelectionRange(p, p); }
    if (i.matches('.sel')) { i.classList.toggle('isi', !!i.value && i.value !== '0'); kotor = true; }
    // Hari kerja perusahaan diterapkan ke semua orang yang angkanya masih sama.
    if (i.id === 'hari-kerja') {
      $$('#isi [data-k=paid_days]').forEach(x => { if (!x.classList.contains('isi') && x.value === (i.dataset.awal || '')) x.value = i.value; });
      i.dataset.awal = i.value; kotor = true;
    }
    if (i.dataset.cari) {
      const q = i.value.toLowerCase();
      $$(i.dataset.cari).forEach(b => b.hidden = !b.textContent.toLowerCase().includes(q));
    }
    if (i.dataset.cocok) {
      const s = +angka(i.value) - +i.dataset.cocok, h = $('#hasil-cocok');
      h.hidden = i.value === ''; h.className = 'lencana ' + (s ? 'bad' : 'ok');
      h.textContent = s ? (s > 0 ? 'Buku kas lebih besar Rp' : 'Buku kas lebih kecil Rp') + rp(Math.abs(s)) : 'Cocok, tidak ada selisih';
    }
  });

  // Tabel isian besar dikirim sebagai satu data, supaya ratusan karyawan tidak melewati batas server.
  document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.sel) {
      const d = {};
      $$(f.dataset.sel + ' tr[data-id]').forEach(r => { d[r.dataset.id] = {}; $$('.sel', r).forEach(i => d[r.dataset.id][i.dataset.k] = i.value); });
      f.elements.data.value = JSON.stringify(d);
      kotor = false;
    }
    if (f.dataset.tanya && !confirm(f.dataset.tanya)) { e.preventDefault(); return; }
    const b = e.submitter; if (b && f.method === 'post' && !f.target) setTimeout(() => b.disabled = true);
  });
  addEventListener('beforeunload', e => { if (kotor) e.preventDefault(); });
  addEventListener('pageshow', e => { if (e.persisted) $$('button[disabled]:not(.mati)').forEach(b => b.disabled = false); });

  // Pilihan yang saling bergantung: perusahaan -> lokasi -> jenis tenaga kerja -> tarif.
  $$('form[data-penempatan]').forEach(f => {
    const P = JSON.parse($('#data-penempatan').textContent), el = f.elements;
    const isi = (s, rows, v) => { s.innerHTML = '<option value="">Pilih</option>' + rows.map(r => `<option value="${r.id}">${r.n.replace(/[&<"]/g, c => ({ '&': '&amp;', '<': '&lt;', '"': '&quot;' }[c]))}</option>`).join(''); s.value = v ?? ''; if (s.selectedIndex < 0) s.value = ''; };
    const lok = v => { isi(el.location_id, (P[el.client_id.value] || { lokasi: [] }).lokasi, v); jen(v ? el.job_type_id.dataset.awal : ''); };
    const jen = v => { const l = (P[el.client_id.value] || { lokasi: [] }).lokasi.find(x => x.id == el.location_id.value); isi(el.job_type_id, l ? l.jenis : [], v); };
    const tarif = () => { const t = ((P[el.client_id.value] || {}).tarif || {})[el.job_type_id.value]; if (t && el.basic) { for (const k in t) if (el[k]) el[k].value = k === 'pay_type' ? t[k] : rp(t[k]); } };
    el.client_id.addEventListener('change', () => lok()); el.location_id.addEventListener('change', () => jen()); el.job_type_id.addEventListener('change', tarif);
    if (el.client_id.value) lok(el.location_id.dataset.awal);
  });

  const salah = document.body.dataset.popup; if (salah && document.getElementById(salah)) buka(document.getElementById(salah));
  const t = $('#toast'); if (t) setTimeout(() => { t.classList.add('pergi'); setTimeout(() => t.remove(), 300); }, t.classList.contains('bad') ? 12000 : 6000);
  setTimeout(() => akar.classList.remove('mulai'), 1200);
})();
