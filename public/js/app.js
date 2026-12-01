/* ============================================================
   ArchHub — application JS (vanilla, no bundler)
   ============================================================ */
(function () {
  'use strict';

  /* ---------- Sidebar (mobile) ---------- */
  const burger = document.querySelector('[data-toggle-sidebar]');
  if (burger) {
    burger.addEventListener('click', () => document.getElementById('sidebar').classList.toggle('show'));
  }

  /* ---------- Persistent desktop sidebar collapse ---------- */
  const sidebar = document.getElementById('sidebar');
  const sidebarToggle = document.querySelector('[data-toggle-sidebar-collapse]');
  const sidebarStorageKey = 'archhub-sidebar-collapsed';
  if (sidebar && sidebarToggle) {
    const isSavedCollapsed = () => {
      try { return localStorage.getItem(sidebarStorageKey) === '1'; }
      catch (_) { return false; }
    };
    const applySidebarState = () => {
      const collapsed = window.innerWidth > 900 && isSavedCollapsed();
      sidebar.classList.toggle('collapsed', collapsed);
      document.body.classList.toggle('sidebar-collapsed', collapsed);
      sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
      sidebarToggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      sidebarToggle.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
      sidebarToggle.dataset.tooltip = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
    };

    sidebarToggle.addEventListener('click', () => {
      try {
        localStorage.setItem(sidebarStorageKey, sidebar.classList.contains('collapsed') ? '0' : '1');
      } catch (_) {}
      applySidebarState();
    });

    applySidebarState();
    window.addEventListener('resize', applySidebarState);
  }

  /* ---------- Topbar account menu ---------- */
  const userMenuWrap = document.querySelector('[data-user-menu-wrap]');
  const userMenuToggle = document.querySelector('[data-user-menu-toggle]');
  const userMenu = document.querySelector('[data-user-menu]');
  if (userMenuWrap && userMenuToggle && userMenu) {
    const setUserMenuOpen = (open) => {
      userMenu.hidden = !open;
      userMenuToggle.setAttribute('aria-expanded', String(open));
    };

    userMenuToggle.addEventListener('click', () => {
      setUserMenuOpen(userMenu.hidden);
    });
    document.addEventListener('click', (event) => {
      if (!userMenuWrap.contains(event.target)) setUserMenuOpen(false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !userMenu.hidden) {
        setUserMenuOpen(false);
        userMenuToggle.focus();
      }
    });
  }

  /* ---------- Replay dashboard chart animations on each Home visit ---------- */
  if (document.querySelector('[data-dashboard-home]')) {
    const chartCards = document.querySelectorAll('[data-dashboard-chart]');
    chartCards.forEach((card, index) => card.style.setProperty('--chart-delay', `${index * 100}ms`));

    const replayDashboardCharts = () => {
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

      const fills = Array.from(document.querySelectorAll('.fill')).map((fill) => {
        const targetWidth = fill.dataset.targetWidth || fill.style.width;
        fill.dataset.targetWidth = targetWidth;
        fill.style.transition = 'none';
        fill.style.width = '0%';
        return { fill, targetWidth };
      });

      document.body.classList.remove('dashboard-animating');
      void document.body.offsetWidth;
      document.body.classList.add('dashboard-animating');

      requestAnimationFrame(() => {
        fills.forEach(({ fill, targetWidth }) => {
          fill.style.transition = '';
          fill.style.width = targetWidth;
        });
      });
    };

    replayDashboardCharts();
    window.addEventListener('pageshow', (event) => {
      if (event.persisted) replayDashboardCharts();
    });
  }

  /* ---------- Modals ---------- */
  function openModal(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
  }
  function closeModal(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.remove('open'); }
    if (!document.querySelector('.ovl.open, .lb.open')) { document.body.style.overflow = ''; }
  }
  window.openModal = openModal;
  window.closeModal = closeModal;

  document.querySelectorAll('[data-open-modal]').forEach((btn) =>
    btn.addEventListener('click', () => openModal(btn.dataset.openModal))
  );
  document.querySelectorAll('[data-close-modal]').forEach((btn) =>
    btn.addEventListener('click', () => closeModal(btn.dataset.closeModal))
  );
  document.querySelectorAll('.ovl').forEach((ovl) =>
    ovl.addEventListener('click', (e) => { if (e.target === ovl) closeModal(ovl.id); })
  );

  /* ---------- Auto-submitting filter form ---------- */
  const filterForm = document.querySelector('[data-filter-form]');
  if (filterForm) {
    filterForm.querySelectorAll('select').forEach((el) =>
      el.addEventListener('change', () => filterForm.submit())
    );
    const search = filterForm.querySelector('input[type="search"], input[name="search"]');
    if (search) {
      let timer;
      search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => filterForm.submit(), 420);
      });
    }
  }

  /* ---------- Upload dropzone ---------- */
  const dz = document.getElementById('dropzone');
  const fileInput = document.getElementById('fileInput');
  if (dz && fileInput) {
    const label = dz.querySelector('[data-dz-label]');
    const original = label ? label.innerHTML : '';

    const showFile = (file) => {
      if (!label) return;
      if (!file) { label.innerHTML = original; return; }
      const kb = file.size / 1024;
      const size = kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : Math.round(kb) + ' KB';
      label.innerHTML =
        '<div class="dz-file"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
        'stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/>' +
        '<path d="m8.4 12.2 2.5 2.5 4.7-5"/></svg><span></span></div>' +
        '<div class="dz-sub">' + size + ' — click to choose a different file</div>';
      label.querySelector('span').textContent = file.name;
    };

    dz.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', () => showFile(fileInput.files[0]));

    ['dragenter', 'dragover'].forEach((evt) =>
      dz.addEventListener(evt, (e) => { e.preventDefault(); dz.classList.add('over'); })
    );
    ['dragleave', 'drop'].forEach((evt) =>
      dz.addEventListener(evt, (e) => { e.preventDefault(); dz.classList.remove('over'); })
    );
    dz.addEventListener('drop', (e) => {
      if (e.dataTransfer.files.length) {
        fileInput.files = e.dataTransfer.files;
        showFile(fileInput.files[0]);
      }
    });
  }

  /* ---------- Delete confirmation ---------- */
  const deleteForm = document.getElementById('deleteForm');
  document.querySelectorAll('[data-delete-url]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!deleteForm) return;
      deleteForm.action = btn.dataset.deleteUrl;
      document.getElementById('delName').textContent = btn.dataset.deleteName || 'This diagram';
      openModal('deleteModal');
    });
  });

  /* ---------- Lightbox ---------- */
  const lb = document.getElementById('lightbox');
  if (lb) {
    const payload = document.getElementById('diagramData');
    const items = payload ? JSON.parse(payload.textContent) : [];
    let index = -1;
    let zoomLevel = 1;

    const canvas = document.getElementById('lbCanvas');
    const el = (id) => document.getElementById(id);

    function applyZoom() {
      canvas.style.transform = 'scale(' + zoomLevel + ')';
      el('zoomVal').textContent = Math.round(zoomLevel * 100) + '%';
    }
    function zoom(delta) {
      zoomLevel = Math.min(2.5, Math.max(0.4, zoomLevel + delta));
      applyZoom();
    }
    function zoomReset() { zoomLevel = 1; applyZoom(); }

    function paint() {
      const d = items[index];
      if (!d) return close();

      el('lbTitle').textContent = d.title;
      el('lbSub').textContent = d.project + ' · ' + d.type + ' · ' + d.version;
      el('lbMeta').textContent = d.format + ' · ' + d.size + ' · uploaded ' + d.date + ' by ' + d.uploader;
      el('lbPos').textContent = index + 1 + ' of ' + items.length;
      el('lbDownload').href = d.download;

      const del = el('lbDelete');
      if (del) {
        del.dataset.deleteUrl = d.destroy;
        del.dataset.deleteName = d.title;
        del.style.display = d.canDelete ? '' : 'none';
      }

      if (d.inline) {
        canvas.innerHTML = '<img src="' + d.file + '" alt="">';
      } else if (d.pdf) {
        canvas.innerHTML = '<iframe src="' + d.file + '" title="' + d.title + '"></iframe>';
      } else {
        canvas.innerHTML =
          '<div class="noprev"><div style="font-size:15px;font-weight:620">No inline preview for ' +
          d.format + ' files</div><div style="font-size:13px;color:#7a8699;margin-top:7px">' +
          'Download the file to open it in your diagram editor.</div></div>';
      }
      zoomReset();
    }

    function open(id) {
      index = items.findIndex((d) => d.id === id);
      if (index < 0) return;
      paint();
      lb.classList.add('open');
      document.body.style.overflow = 'hidden';
    }
    function close() {
      lb.classList.remove('open');
      index = -1;
      if (!document.querySelector('.ovl.open')) document.body.style.overflow = '';
    }
    function step(n) {
      if (!items.length) return;
      index = (index + n + items.length) % items.length;
      paint();
    }

    document.querySelectorAll('[data-open-diagram]').forEach((btn) =>
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        open(Number(btn.dataset.openDiagram));
      })
    );

    el('lbClose').addEventListener('click', close);
    el('zoomIn').addEventListener('click', () => zoom(0.15));
    el('zoomOut').addEventListener('click', () => zoom(-0.15));
    el('zoomResetBtn').addEventListener('click', zoomReset);
    el('lbPrev').addEventListener('click', () => step(-1));
    el('lbNext').addEventListener('click', () => step(1));

    document.addEventListener('keydown', (e) => {
      if (!lb.classList.contains('open')) return;
      if (e.key === 'ArrowRight') step(1);
      if (e.key === 'ArrowLeft') step(-1);
      if (e.key === '+' || e.key === '=') zoom(0.15);
      if (e.key === '-') zoom(-0.15);
    });

    window.closeLightbox = close;
  }

  /* ---------- Escape closes the topmost layer ---------- */
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const open = document.querySelector('.lb.open');
    if (open && window.closeLightbox) return window.closeLightbox();
    document.querySelectorAll('.ovl.open').forEach((o) => closeModal(o.id));
  });

  /* ---------- Toasts ---------- */
  window.toast = function (msg) {
    const wrap = document.getElementById('toasts');
    if (!wrap) return;
    const t = document.createElement('div');
    t.className = 'toast';
    t.innerHTML =
      '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#34d399" stroke-width="2.3" ' +
      'stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/>' +
      '<path d="m8.4 12.2 2.5 2.5 4.7-5"/></svg><span></span>';
    t.querySelector('span').textContent = msg;
    wrap.appendChild(t);
    setTimeout(() => {
      t.style.transition = 'opacity .25s, transform .25s';
      t.style.opacity = '0';
      t.style.transform = 'translateX(20px)';
      setTimeout(() => t.remove(), 250);
    }, 2800);
  };

  const flash = document.getElementById('flash');
  if (flash && flash.dataset.message) window.toast(flash.dataset.message);

  /* ---------- Settings toggles (visual only until persisted) ---------- */
  document.querySelectorAll('[data-switch]').forEach((sw) =>
    sw.addEventListener('click', () => sw.classList.toggle('on'))
  );
})();
