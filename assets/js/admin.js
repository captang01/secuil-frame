(function () {
  'use strict';

  var root = document.documentElement;
  var themeToggle = document.getElementById('adminThemeToggle');
  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('sf_theme', next); } catch (err) {}
    });
  }

  var sidebar = document.getElementById('adminSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  var openBtn = document.getElementById('mobileMenuBtn');
  var closeBtn = document.getElementById('sidebarCloseBtn');

  function setDrawer(open) {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('is-open', open);
    backdrop.classList.toggle('is-open', open);
  }

  if (openBtn) openBtn.addEventListener('click', function () { setDrawer(true); });
  if (closeBtn) closeBtn.addEventListener('click', function () { setDrawer(false); });
  if (backdrop) backdrop.addEventListener('click', function () { setDrawer(false); });

  // Confirmation on destructive delete forms
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      var msg = form.getAttribute('data-confirm') || 'Yakin ingin menghapus data ini?';
      if (!window.confirm(msg)) {
        ev.preventDefault();
      }
    });
  });

  // Live image preview for file inputs
  document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      var targetId = input.getAttribute('data-preview');
      var img = document.getElementById(targetId);
      if (!img || !input.files || !input.files[0]) return;
      var reader = new FileReader();
      reader.onload = function (e) {
        img.src = e.target.result;
        img.hidden = false;
      };
      reader.readAsDataURL(input.files[0]);
    });
  });
})();
