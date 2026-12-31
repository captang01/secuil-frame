(function () {
  'use strict';

  var data = window.SF_DATA || { packages: [], lightbox: [], comparisons: [] };
  var root = document.documentElement;
  var header = document.getElementById('siteHeader');
  var menuToggle = document.getElementById('menuToggle');
  var navLinks = document.getElementById('navLinks');
  var themeToggle = document.getElementById('themeToggle');

  function formatRupiah(amount) {
    var num = Math.max(0, Number(amount) || 0);
    return 'Rp' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  // 1. Theme toggle (Light / Dark)
  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('sf_theme', next); } catch (err) {}
    });
  }

  // 2. Sticky scrolled header separation
  function syncHeader() {
    if (!header) return;
    var menuOpen = navLinks && navLinks.classList.contains('is-open');
    header.classList.toggle('is-scrolled', window.scrollY > 36 || Boolean(menuOpen));
  }
  window.addEventListener('scroll', syncHeader, { passive: true });
  syncHeader();

  // 3. Mobile navigation drawer
  if (menuToggle && navLinks) {
    menuToggle.addEventListener('click', function () {
      var expanded = menuToggle.getAttribute('aria-expanded') === 'true';
      menuToggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      navLinks.classList.toggle('is-open', !expanded);
      syncHeader();
    });

    navLinks.querySelectorAll('a').forEach(function (link) {
      link.addEventListener('click', function () {
        menuToggle.setAttribute('aria-expanded', 'false');
        navLinks.classList.remove('is-open');
        syncHeader();
      });
    });
  }

  // 4. Portfolio segmented filter
  var portFilter = document.getElementById('portfolioFilter');
  var portCards = document.querySelectorAll('.portfolio-card');
  if (portFilter) {
    portFilter.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-port-filter]');
      if (!btn) return;
      var filter = btn.getAttribute('data-port-filter');
      portFilter.querySelectorAll('[role="tab"]').forEach(function (tab) {
        var active = tab === btn;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      portCards.forEach(function (card) {
        var match = filter === 'all' || card.getAttribute('data-type') === filter;
        card.hidden = !match;
      });
    });
  }

  // 5. Packages segmented filter + link jump from Services
  var pkgFilter = document.getElementById('packageFilter');
  var pkgCards = document.querySelectorAll('.package-card');

  function applyPkgFilter(filter) {
    if (!pkgFilter) return;
    pkgFilter.querySelectorAll('[role="tab"]').forEach(function (tab) {
      var active = tab.getAttribute('data-pkg-filter') === filter;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    pkgCards.forEach(function (card) {
      var match = filter === 'all' || card.getAttribute('data-pkg-type') === filter;
      card.hidden = !match;
    });
  }

  if (pkgFilter) {
    pkgFilter.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-pkg-filter]');
      if (!btn) return;
      applyPkgFilter(btn.getAttribute('data-pkg-filter'));
    });
  }

  document.querySelectorAll('[data-filter-target]').forEach(function (svcLink) {
    svcLink.addEventListener('click', function () {
      applyPkgFilter(svcLink.getAttribute('data-filter-target'));
    });
  });

  // 6. Interactive Before / After comparison slider
  var baStage = document.getElementById('baStage');
  var baRange = document.getElementById('baRange');
  var baAfterImg = document.getElementById('baAfterImg');
  var baBeforeImg = document.getElementById('baBeforeImg');
  var compareCaption = document.getElementById('compareCaption');
  var compareTabs = document.getElementById('compareTabs');

  if (baStage && baRange) {
    function setBaPos(val) {
      var pct = Math.max(0, Math.min(100, Number(val)));
      baStage.style.setProperty('--ba-pos', pct + '%');
      baRange.value = String(Math.round(pct));
    }

    baRange.addEventListener('input', function () {
      setBaPos(baRange.value);
    });

    if (compareTabs) {
      compareTabs.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-compare-idx]');
        if (!btn) return;
        var idx = Number(btn.getAttribute('data-compare-idx'));
        var item = data.comparisons[idx];
        if (!item) return;

        compareTabs.querySelectorAll('[role="tab"]').forEach(function (tab) {
          var active = tab === btn;
          tab.classList.toggle('is-active', active);
          tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        baAfterImg.src = item.after;
        baAfterImg.alt = 'Sesudah diedit: ' + item.title;
        baBeforeImg.src = item.before;
        baBeforeImg.alt = 'Sebelum diedit: ' + item.title;
        if (compareCaption) compareCaption.textContent = item.caption;
        setBaPos(50);
      });
    }
  }

  // 7. Lightbox modal
  var lightboxModal = document.getElementById('lightboxModal');
  var lbImage = document.getElementById('lbImage');
  var lbTitle = document.getElementById('lightboxTitle');
  var lbDesc = document.getElementById('lbDesc');
  var lbPrev = document.getElementById('lbPrev');
  var lbNext = document.getElementById('lbNext');
  var lbIndex = 0;

  function openModal(el) {
    if (!el) return;
    el.hidden = false;
    document.body.classList.add('modal-open');
  }

  function closeModal(el) {
    if (!el) return;
    el.hidden = true;
    var anyOpen = document.querySelector('.modal:not([hidden])');
    if (!anyOpen) document.body.classList.remove('modal-open');
  }

  function renderLightbox(idx) {
    var list = data.lightbox || [];
    if (!list.length) return;
    lbIndex = (idx + list.length) % list.length;
    var item = list[lbIndex];
    lbImage.src = item.image;
    lbImage.alt = item.title;
    lbTitle.textContent = item.title;
    lbDesc.textContent = item.caption || (item.category ? item.category : '');
  }

  document.querySelectorAll('[data-lightbox-index]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      renderLightbox(Number(btn.getAttribute('data-lightbox-index')));
      openModal(lightboxModal);
    });
  });

  if (lbPrev) lbPrev.addEventListener('click', function () { renderLightbox(lbIndex - 1); });
  if (lbNext) lbNext.addEventListener('click', function () { renderLightbox(lbIndex + 1); });

  // Close buttons & backdrops
  document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-close-modal');
      closeModal(document.getElementById(id));
    });
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      document.querySelectorAll('.modal:not([hidden])').forEach(closeModal);
    } else if (lightboxModal && !lightboxModal.hidden) {
      if (ev.key === 'ArrowLeft') renderLightbox(lbIndex - 1);
      if (ev.key === 'ArrowRight') renderLightbox(lbIndex + 1);
    }
  });

  // 8. Booking modal & server-backed WhatsApp redirect
  var bookingModal = document.getElementById('bookingModal');
  var bookingForm = document.getElementById('bookingForm');
  var bookingSuccess = document.getElementById('bookingSuccess');
  var bookingError = document.getElementById('bookingError');
  var bookingSubmit = document.getElementById('bookingSubmit');
  var bookType = document.getElementById('bookType');
  var bookPackage = document.getElementById('bookPackage');
  var bookQty = document.getElementById('bookQty');
  var bookEstimate = document.getElementById('bookEstimate');
  var bookDate = document.getElementById('bookDate');

  if (bookDate) {
    var today = new Date();
    var yyyy = today.getFullYear();
    var mm = String(today.getMonth() + 1).padStart(2, '0');
    var dd = String(today.getDate()).padStart(2, '0');
    bookDate.min = yyyy + '-' + mm + '-' + dd;
  }

  function populatePackages(type, preselectId) {
    if (!bookPackage) return;
    bookPackage.innerHTML = '';
    var customOpt = document.createElement('option');
    customOpt.value = '0';
    customOpt.textContent = type === 'edit'
      ? 'Konsultasi edit foto kustom'
      : 'Konsultasi sesi foto kustom';
    bookPackage.appendChild(customOpt);

    (data.packages || []).forEach(function (pkg) {
      if (pkg.type !== type) return;
      var opt = document.createElement('option');
      opt.value = String(pkg.id);
      opt.textContent = pkg.name + ' (' + formatRupiah(pkg.price) + ')';
      bookPackage.appendChild(opt);
    });

    if (preselectId) {
      bookPackage.value = String(preselectId);
    }
    updateEstimate();
  }

  function updateEstimate() {
    if (!bookPackage || !bookEstimate || !bookQty) return;
    var pkgId = Number(bookPackage.value);
    var qty = Math.max(1, Number(bookQty.value) || 1);
    if (pkgId <= 0) {
      bookEstimate.textContent = 'Menunggu penawaran';
      return;
    }
    var found = (data.packages || []).find(function (p) { return p.id === pkgId; });
    if (!found) {
      bookEstimate.textContent = 'Menunggu penawaran';
      return;
    }
    bookEstimate.textContent = formatRupiah(found.price * qty);
  }

  if (bookType) {
    bookType.addEventListener('change', function () {
      populatePackages(bookType.value, 0);
    });
  }
  if (bookPackage) bookPackage.addEventListener('change', updateEstimate);
  if (bookQty) bookQty.addEventListener('input', updateEstimate);

  document.querySelectorAll('[data-open-booking]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (bookingForm && bookingSuccess) {
        bookingForm.hidden = false;
        bookingSuccess.hidden = true;
      }
      if (bookingError) {
        bookingError.hidden = true;
        bookingError.textContent = '';
      }
      var reqType = btn.getAttribute('data-pkg-type') || 'foto';
      var reqPkg = Number(btn.getAttribute('data-pkg-id') || 0);
      if (bookType) bookType.value = reqType;
      populatePackages(reqType, reqPkg);
      openModal(bookingModal);
      var nameInput = document.getElementById('bookName');
      if (nameInput) setTimeout(function () { nameInput.focus(); }, 60);
    });
  });

  if (bookingForm) {
    bookingForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (bookingError) {
        bookingError.hidden = true;
        bookingError.textContent = '';
      }

      var payload = {
        csrf_token: document.getElementById('csrfToken').value,
        service_type: bookType.value,
        package_id: Number(bookPackage.value),
        qty: Math.max(1, Number(bookQty.value) || 1),
        client_name: document.getElementById('bookName').value.trim(),
        client_phone: document.getElementById('bookPhone').value.trim(),
        preferred_date: document.getElementById('bookDate').value,
        notes: document.getElementById('bookNotes').value.trim()
      };

      if (payload.client_name.length < 2) {
        bookingError.textContent = 'Mohon isi nama lengkap Anda.';
        bookingError.hidden = false;
        return;
      }
      if (payload.client_phone.length < 8) {
        bookingError.textContent = 'Mohon isi nomor WhatsApp yang aktif.';
        bookingError.hidden = false;
        return;
      }

      var origLabel = bookingSubmit.textContent;
      bookingSubmit.disabled = true;
      bookingSubmit.textContent = 'Menyimpan pesanan...';

      fetch('api/order.php?action=create', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      })
        .then(function (res) {
          return res.json().then(function (json) {
            return { status: res.status, body: json };
          });
        })
        .then(function (result) {
          if (!result.body || !result.body.ok) {
            bookingError.textContent = (result.body && result.body.message) || 'Terjadi kendala saat menyimpan pesanan.';
            bookingError.hidden = false;
            return;
          }

          document.getElementById('successOrderCode').textContent = result.body.order_code;
          document.getElementById('successPkgName').textContent = result.body.package_name;
          document.getElementById('successTotal').textContent = result.body.total_label;

          var waBtn = document.getElementById('successWaBtn');
          var waNote = document.getElementById('successWaNote');
          if (result.body.wa_configured && result.body.whatsapp_url) {
            waBtn.href = result.body.whatsapp_url;
            waBtn.hidden = false;
            waNote.hidden = true;
          } else {
            waBtn.hidden = true;
            waNote.hidden = false;
          }

          bookingForm.reset();
          bookingForm.hidden = true;
          bookingSuccess.hidden = false;
        })
        .catch(function () {
          bookingError.textContent = 'Koneksi terputus. Pastikan jaringan stabil lalu coba lagi.';
          bookingError.hidden = false;
        })
        .finally(function () {
          bookingSubmit.disabled = false;
          bookingSubmit.textContent = origLabel;
        });
    });
  }

  // Copy order code
  var copyBtn = document.getElementById('copyOrderCode');
  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var codeText = document.getElementById('successOrderCode').textContent;
      if (navigator.clipboard && codeText) {
        navigator.clipboard.writeText(codeText).then(function () {
          var label = copyBtn.querySelector('span');
          if (label) {
            var prev = label.textContent;
            label.textContent = 'Tersalin';
            setTimeout(function () { label.textContent = prev; }, 1600);
          }
        }).catch(function () {});
      }
    });
  }

  // 9. Order tracking form
  var trackForm = document.getElementById('trackForm');
  var trackResult = document.getElementById('trackResult');

  function makeEl(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text !== undefined) el.textContent = text;
    return el;
  }

  if (trackForm && trackResult) {
    trackForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var code = document.getElementById('trackCode').value.trim().toUpperCase();
      if (!code) return;

      trackResult.hidden = false;
      trackResult.classList.remove('is-error');
      trackResult.textContent = 'Memeriksa kode pesanan...';

      fetch('api/order.php?action=track&code=' + encodeURIComponent(code))
        .then(function (res) { return res.json(); })
        .then(function (json) {
          trackResult.innerHTML = '';
          if (!json || !json.ok || !json.order) {
            trackResult.classList.add('is-error');
            trackResult.textContent = (json && json.message) || 'Pesanan tidak ditemukan.';
            return;
          }
          var o = json.order;
          var head = makeEl('div', 'track-head');
          head.appendChild(makeEl('span', 'track-code', o.order_code));
          var statusWrap = makeEl('span', 'track-status');
          statusWrap.appendChild(makeEl('span', 'status-dot ' + o.status));
          statusWrap.appendChild(document.createTextNode(o.status_label));
          head.appendChild(statusWrap);
          trackResult.appendChild(head);

          var meta = makeEl('div', 'track-meta');
          var items = [
            ['Pemesan', o.client_name],
            ['Layanan', o.service_type],
            ['Paket', o.package_name + ' (x' + o.qty + ')'],
            ['Estimasi', o.total_label],
            ['Tanggal rencana', o.preferred_date],
            ['Diperbarui', o.updated_at]
          ];
          items.forEach(function (pair) {
            var box = makeEl('div', '');
            box.appendChild(makeEl('span', '', pair[0]));
            box.appendChild(makeEl('strong', '', pair[1]));
            meta.appendChild(box);
          });
          trackResult.appendChild(meta);

          if (o.admin_note) {
            trackResult.appendChild(makeEl('p', 'track-note', 'Catatan admin: ' + o.admin_note));
          }
        })
        .catch(function () {
          trackResult.classList.add('is-error');
          trackResult.textContent = 'Gagal terhubung ke server. Silakan coba kembali.';
        });
    });
  }
})();
