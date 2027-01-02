(function () {
  'use strict';

  var data = window.SF_DATA || { packages: [], lightbox: [], comparisons: [] };
  var root = document.documentElement;
  var body = document.body;
  var header = document.getElementById('siteHeader');
  var menuToggle = document.getElementById('menuToggle');
  var navLinks = document.getElementById('navLinks');
  var themeToggle = document.getElementById('themeToggle');
  var backToTop = document.getElementById('backToTop');
  var bttCircle = backToTop ? backToTop.querySelector('.btt-progress circle') : null;
  var bttCircumference = 2 * Math.PI * 22;

  var mqHover = window.matchMedia ? window.matchMedia('(hover: hover) and (pointer: fine)') : null;
  var mqReduced = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var mqMobile = window.matchMedia ? window.matchMedia('(max-width: 760px)') : null;

  var canHover = Boolean(mqHover && mqHover.matches);
  var prefersReducedMotion = Boolean(mqReduced && mqReduced.matches);

  var gsap = window.gsap || null;
  var ScrollTrigger = window.ScrollTrigger || null;
  var hasLenis = typeof window.Lenis === 'function' && canHover && !prefersReducedMotion;
  var hasGsap = Boolean(gsap && !prefersReducedMotion);
  var hasScrollTrigger = Boolean(hasGsap && ScrollTrigger);
  var hasAos = Boolean(window.AOS && typeof window.AOS.init === 'function' && !prefersReducedMotion);

  var lenis = null;
  var lenisRafId = 0;
  var resizeTimer = 0;
  var scrollRafId = 0;
  var revealRafId = 0;
  var revealObserver = null;
  var cachedMaxScroll = 0;
  var lastViewportW = window.innerWidth || 0;

  var cardSelectors = [
    '.service-item',
    '.portfolio-card',
    '.package-card',
    '.steps-list li',
    '.testimonial-card'
  ];

  if (hasScrollTrigger) {
    gsap.registerPlugin(ScrollTrigger);
    ScrollTrigger.config({ ignoreMobileResize: true });
  }

  function isMobileNow() {
    return Boolean(mqMobile && mqMobile.matches);
  }

  function getHeaderOffset() {
    var scrolledH = isMobileNow() ? 60 : 62;
    return -(scrolledH + 20);
  }

  function formatRupiah(amount) {
    var num = Math.max(0, Number(amount) || 0);
    return 'Rp' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function getScrollY() {
    return window.scrollY || window.pageYOffset || root.scrollTop || 0;
  }

  function anyModalOpen() {
    return Boolean(document.querySelector('.modal:not([hidden])'));
  }

  function syncLenisLock() {
    if (!lenis) return;
    var menuOpen = Boolean(navLinks && navLinks.classList.contains('is-open'));
    if (anyModalOpen() || menuOpen) {
      lenis.stop();
    } else {
      lenis.start();
    }
  }

  // 1. Theme toggle (Light / Dark)
  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('sf_theme', next); } catch (err) {}
    });
  }

  // 2. Sticky scrolled header + Back to Top progress ring
  function updateScrollMetrics() {
    cachedMaxScroll = Math.max(0, root.scrollHeight - window.innerHeight);
  }

  function syncHeader(scrollY) {
    if (!header) return;
    var y = typeof scrollY === 'number' ? scrollY : getScrollY();
    var menuOpen = navLinks && navLinks.classList.contains('is-open');
    header.classList.toggle('is-scrolled', y > 36 || Boolean(menuOpen));
  }

  function syncBackToTop(scrollY) {
    if (!backToTop) return;
    var y = typeof scrollY === 'number' ? scrollY : getScrollY();
    var visible = y > 400;
    backToTop.classList.toggle('is-visible', visible);
    backToTop.setAttribute('aria-hidden', visible ? 'false' : 'true');
    backToTop.setAttribute('tabindex', visible ? '0' : '-1');

    if (bttCircle) {
      var progress = cachedMaxScroll > 0 ? Math.min(1, Math.max(0, y / cachedMaxScroll)) : 0;
      bttCircle.style.strokeDashoffset = (bttCircumference * (1 - progress)).toFixed(2);
    }
  }

  function syncScrollUI(scrollY) {
    syncHeader(scrollY);
    syncBackToTop(scrollY);
  }

  // 3. Scroll reveal helpers (aktif di desktop & HP, anti nyangkut opacity: 0)
  function revealPassedAos() {
    if (!hasAos) return;
    var vh = window.innerHeight || root.clientHeight || 800;
    var threshold = vh * 0.96;
    document.querySelectorAll('[data-aos]:not(.aos-animate)').forEach(function (el) {
      var rect = el.getBoundingClientRect();
      if (rect.bottom < 0 || rect.top <= threshold) {
        el.classList.add('aos-animate');
      }
    });
  }

  function resetCardState(card) {
    if (!card) return;
    if (hasGsap) gsap.killTweensOf(card);
    card.classList.remove('sf-reveal-pending', 'gsap-entering');
    if (hasGsap) {
      gsap.set(card, { clearProps: 'transform,opacity,willChange' });
    }
    if (revealObserver) revealObserver.unobserve(card);
  }

  function markCardVisible(card) {
    if (!card) return;
    card.dataset.gsapDone = '1';
    resetCardState(card);
  }

  function animateCardsIn(cards, isFilterSwap) {
    var targets = Array.prototype.slice.call(cards).filter(function (el) {
      return el && !el.hidden;
    });
    if (!targets.length) return;

    targets.forEach(function (el) {
      el.dataset.gsapDone = '1';
      el.classList.remove('sf-reveal-pending');
      if (revealObserver) revealObserver.unobserve(el);
    });

    if (!hasGsap) {
      targets.forEach(markCardVisible);
      return;
    }

    var mobile = isMobileNow();
    var staggerSec = mobile ? 0.05 : 0.06;
    var durationSec = isFilterSwap ? 0.32 : (mobile ? 0.44 : 0.48);
    var fromY = isFilterSwap ? 12 : (mobile ? 14 : 18);

    targets.forEach(function (el) {
      el.classList.add('gsap-entering');
    });

    gsap.killTweensOf(targets);
    gsap.fromTo(
      targets,
      { opacity: 0, y: fromY },
      {
        opacity: 1,
        y: 0,
        duration: durationSec,
        ease: 'power3.out',
        stagger: staggerSec,
        overwrite: 'auto',
        onComplete: function () {
          targets.forEach(function (el) {
            el.classList.remove('gsap-entering');
          });
          gsap.set(targets, { clearProps: 'transform,opacity,willChange' });
        }
      }
    );
  }

  function revealPassedCards() {
    revealPassedAos();
    var vh = window.innerHeight || root.clientHeight || 800;
    var threshold = vh * 0.96;

    cardSelectors.forEach(function (selector) {
      var inView = [];
      document.querySelectorAll(selector).forEach(function (el) {
        if (el.hidden) return;
        if (!hasGsap) {
          if (el.classList.contains('sf-reveal-pending')) markCardVisible(el);
          return;
        }
        if (el.dataset.gsapDone === '1') {
          el.classList.remove('sf-reveal-pending');
          return;
        }
        var rect = el.getBoundingClientRect();
        if (rect.bottom < 0) {
          markCardVisible(el);
        } else if (rect.top <= threshold) {
          inView.push(el);
        }
      });
      if (inView.length) animateCardsIn(inView, false);
    });
  }

  function scheduleRevealCheck() {
    if (revealRafId) return;
    revealRafId = window.requestAnimationFrame(function () {
      revealRafId = 0;
      revealPassedCards();
    });
  }

  function initCardAnimations() {
    if (!hasGsap || !('IntersectionObserver' in window)) return;

    var vh = window.innerHeight || root.clientHeight || 800;
    var threshold = vh * 0.95;
    var pending = [];

    cardSelectors.forEach(function (selector) {
      document.querySelectorAll(selector).forEach(function (el) {
        if (el.hidden) return;
        var rect = el.getBoundingClientRect();
        if (rect.top <= threshold) {
          markCardVisible(el);
        } else {
          el.classList.add('sf-reveal-pending');
          pending.push(el);
        }
      });
    });

    if (!pending.length) return;

    revealObserver = new window.IntersectionObserver(function (entries) {
      var entering = [];
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        revealObserver.unobserve(el);
        if (!el.hidden && el.dataset.gsapDone !== '1') {
          entering.push(el);
        }
      });
      if (entering.length) animateCardsIn(entering, false);
    }, {
      rootMargin: '0px 0px 24px 0px',
      threshold: 0.01
    });

    pending.forEach(function (el) {
      revealObserver.observe(el);
    });
  }

  function syncLayout() {
    updateScrollMetrics();
    if (lenis && typeof lenis.resize === 'function') {
      lenis.resize();
    }
    if (hasScrollTrigger) {
      ScrollTrigger.refresh();
    }
    revealPassedCards();
    if (hasAos && typeof window.AOS.refresh === 'function') {
      window.AOS.refresh();
    }
    syncBackToTop(getScrollY());
  }

  // 4. Dropdown Menu (Info)
  var dropdowns = Array.prototype.slice.call(document.querySelectorAll('[data-dropdown]'));

  function setDropdownOpen(dd, open) {
    if (!dd) return;
    var toggle = dd.querySelector('.nav-dropdown-toggle');
    dd.classList.toggle('is-open', open);
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function closeAllDropdowns(except) {
    dropdowns.forEach(function (dd) {
      if (dd !== except) setDropdownOpen(dd, false);
    });
  }

  dropdowns.forEach(function (dd) {
    var toggle = dd.querySelector('.nav-dropdown-toggle');
    if (toggle) {
      toggle.addEventListener('click', function (ev) {
        ev.stopPropagation();
        var nextOpen = !dd.classList.contains('is-open');
        closeAllDropdowns(dd);
        setDropdownOpen(dd, nextOpen);
      });
    }

    dd.addEventListener('focusout', function (ev) {
      if (mqMobile && mqMobile.matches) return;
      if (!dd.contains(ev.relatedTarget)) {
        setDropdownOpen(dd, false);
      }
    });
  });

  document.addEventListener('click', function (ev) {
    if (!dropdowns.length) return;
    var clickedInside = dropdowns.some(function (dd) { return dd.contains(ev.target); });
    if (!clickedInside) closeAllDropdowns(null);
  });

  // 5. Mobile navigation drawer
  function setMenuOpen(open) {
    if (!menuToggle || !navLinks) return;
    menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    navLinks.classList.toggle('is-open', open);
    if (!open) closeAllDropdowns(null);
    syncHeader(getScrollY());
    syncLenisLock();
  }

  if (menuToggle && navLinks) {
    menuToggle.addEventListener('click', function () {
      var expanded = menuToggle.getAttribute('aria-expanded') === 'true';
      setMenuOpen(!expanded);
    });

    navLinks.querySelectorAll('a').forEach(function (link) {
      link.addEventListener('click', function () {
        closeAllDropdowns(null);
        if (navLinks.classList.contains('is-open')) {
          setMenuOpen(false);
        }
      });
    });
  }

  window.addEventListener('resize', function () {
    var curW = window.innerWidth || 0;
    var widthChanged = curW !== lastViewportW;
    lastViewportW = curW;

    if (navLinks && mqMobile && !mqMobile.matches && navLinks.classList.contains('is-open')) {
      setMenuOpen(false);
    }

    // Abaikan resize tinggi saja akibat address bar Chrome HP saat scroll
    if (!widthChanged && isMobileNow()) {
      updateScrollMetrics();
      syncBackToTop(getScrollY());
      return;
    }

    if (lenis && typeof lenis.resize === 'function') {
      lenis.resize();
    }
    updateScrollMetrics();
    syncBackToTop(getScrollY());

    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(syncLayout, 150);
  }, { passive: true });

  // 6. Smooth Scrolling (Lenis khusus desktop mouse; HP pakai native scroll rAF)
  if (hasLenis) {
    lenis = new window.Lenis({
      duration: 1.05,
      easing: function (t) {
        return Math.min(1, 1.001 - Math.pow(2, -10 * t));
      },
      smoothWheel: true,
      autoRaf: false
    });

    lenis.on('scroll', function (ev) {
      var y = ev && typeof ev.scroll === 'number' ? ev.scroll : getScrollY();
      syncScrollUI(y);
      scheduleRevealCheck();
      if (hasScrollTrigger) ScrollTrigger.update();
    });

    if (hasGsap) {
      gsap.ticker.add(function (time) {
        if (lenis) lenis.raf(time * 1000);
      });
      gsap.ticker.lagSmoothing(0);
    } else {
      function runLenisRaf(time) {
        lenis.raf(time);
        lenisRafId = window.requestAnimationFrame(runLenisRaf);
      }
      lenisRafId = window.requestAnimationFrame(runLenisRaf);
    }
  }

  window.addEventListener('scroll', function () {
    if (scrollRafId) return;
    scrollRafId = window.requestAnimationFrame(function () {
      scrollRafId = 0;
      syncScrollUI(getScrollY());
      revealPassedCards();
    });
  }, { passive: true });

  updateScrollMetrics();
  syncScrollUI(getScrollY());

  // Anchor navigation terhubung ke Lenis dengan offset sticky header
  document.addEventListener('click', function (ev) {
    var link = ev.target && ev.target.closest ? ev.target.closest('a[href^="#"]') : null;
    if (!link) return;
    var href = link.getAttribute('href');
    if (!href || href === '#' || href.length < 2) return;
    var target = document.getElementById(href.slice(1));
    if (!target) return;

    ev.preventDefault();
    if (lenis) {
      syncLayout();
      lenis.scrollTo(href === '#beranda' ? 0 : target, {
        offset: href === '#beranda' ? 0 : getHeaderOffset(),
        duration: 0.95
      });
    } else {
      target.scrollIntoView({
        behavior: prefersReducedMotion ? 'auto' : 'smooth',
        block: 'start'
      });
    }
    scheduleRevealCheck();
    if (window.history && window.history.pushState) {
      try { window.history.pushState(null, '', href); } catch (err) {}
    }
  });

  if (backToTop) {
    backToTop.addEventListener('click', function () {
      if (lenis) {
        lenis.scrollTo(0, { duration: 0.95 });
      } else {
        window.scrollTo({
          top: 0,
          behavior: prefersReducedMotion ? 'auto' : 'smooth'
        });
      }
    });
  }

  // 7. AOS fade-up (section fitur, 600ms) + card reveal init
  if (hasAos) {
    root.classList.add('sf-aos-on');
    window.AOS.init({
      duration: 600,
      easing: 'ease-out-cubic',
      once: true,
      offset: isMobileNow() ? 24 : 60,
      anchorPlacement: 'top-bottom'
    });
    revealPassedAos();
  } else {
    document.querySelectorAll('[data-aos]').forEach(function (el) {
      el.classList.add('aos-animate');
    });
  }

  updateScrollMetrics();
  initCardAnimations();

  if ('ResizeObserver' in window && body) {
    var bodyObserver = new window.ResizeObserver(function () {
      updateScrollMetrics();
      syncBackToTop(getScrollY());
    });
    bodyObserver.observe(body);
  }

  window.requestAnimationFrame(syncLayout);
  window.addEventListener('load', syncLayout);
  window.addEventListener('pageshow', syncLayout);
  window.addEventListener('hashchange', scheduleRevealCheck);
  window.setTimeout(revealPassedCards, 1400);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(syncLayout);
  }

  // 8. Portfolio segmented filter
  var portFilter = document.getElementById('portfolioFilter');
  var portCards = document.querySelectorAll('.portfolio-card');
  if (portFilter) {
    portFilter.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-port-filter]');
      if (!btn || btn.classList.contains('is-active')) return;
      var filter = btn.getAttribute('data-port-filter');
      portFilter.querySelectorAll('[role="tab"]').forEach(function (tab) {
        var active = tab === btn;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      var toShow = [];
      portCards.forEach(function (card) {
        var match = filter === 'all' || card.getAttribute('data-type') === filter;
        if (!match) {
          resetCardState(card);
          card.hidden = true;
          return;
        }
        var wasHidden = card.hidden;
        card.hidden = false;
        if (wasHidden || card.dataset.gsapDone !== '1') {
          toShow.push(card);
        }
      });

      if (toShow.length) animateCardsIn(toShow, true);
      syncLayout();
    });
  }

  // 9. Packages segmented filter + link jump from Services
  var pkgFilter = document.getElementById('packageFilter');
  var pkgCards = document.querySelectorAll('.package-card');

  function applyPkgFilter(filter) {
    if (!pkgFilter) return;
    var targetFilter = filter || 'all';
    var tabs = pkgFilter.querySelectorAll('[role="tab"]');
    var hasTab = Array.prototype.some.call(tabs, function (tab) {
      return tab.getAttribute('data-pkg-filter') === targetFilter;
    });
    if (!hasTab) targetFilter = 'all';

    tabs.forEach(function (tab) {
      var active = tab.getAttribute('data-pkg-filter') === targetFilter;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    var toShow = [];
    pkgCards.forEach(function (card) {
      var match = targetFilter === 'all' || card.getAttribute('data-pkg-type') === targetFilter;
      if (!match) {
        resetCardState(card);
        card.hidden = true;
        return;
      }
      var wasHidden = card.hidden;
      card.hidden = false;
      if (wasHidden || card.dataset.gsapDone !== '1') {
        toShow.push(card);
      }
    });

    if (toShow.length) animateCardsIn(toShow, true);
    syncLayout();
  }

  if (pkgFilter) {
    pkgFilter.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-pkg-filter]');
      if (!btn || btn.classList.contains('is-active')) return;
      applyPkgFilter(btn.getAttribute('data-pkg-filter'));
    });
  }

  document.querySelectorAll('[data-filter-target]').forEach(function (svcLink) {
    svcLink.addEventListener('click', function () {
      applyPkgFilter(svcLink.getAttribute('data-filter-target'));
    });
  });

  // 10. Spotlight Card (desktop mouse)
  if (canHover) {
    var spotlightCards = document.querySelectorAll('.service-item, .package-card, .testimonial-card');
    spotlightCards.forEach(function (card) {
      var rafId = 0;
      var lastEv = null;
      card.addEventListener('pointermove', function (ev) {
        if (ev.pointerType !== 'mouse') return;
        lastEv = ev;
        if (rafId) return;
        rafId = window.requestAnimationFrame(function () {
          rafId = 0;
          if (!lastEv) return;
          var rect = card.getBoundingClientRect();
          card.style.setProperty('--mx', (lastEv.clientX - rect.left).toFixed(1) + 'px');
          card.style.setProperty('--my', (lastEv.clientY - rect.top).toFixed(1) + 'px');
        });
      }, { passive: true });
    });
  }

  // 11. Tilt Card (hanya paket unggulan agar harga tetap nyaman dibaca)
  if (canHover && !prefersReducedMotion) {
    var tiltCards = document.querySelectorAll('.package-card.is-featured');
    tiltCards.forEach(function (card) {
      var rafId = 0;
      var lastEv = null;
      var maxTilt = 4.5;

      function resetTilt() {
        if (rafId) {
          window.cancelAnimationFrame(rafId);
          rafId = 0;
        }
        card.classList.remove('is-tilting');
        card.style.setProperty('--tilt-x', '0deg');
        card.style.setProperty('--tilt-y', '0deg');
      }

      card.addEventListener('pointermove', function (ev) {
        if (ev.pointerType !== 'mouse' || card.classList.contains('gsap-entering')) return;
        lastEv = ev;
        card.classList.add('is-tilting');
        if (rafId) return;
        rafId = window.requestAnimationFrame(function () {
          rafId = 0;
          if (!lastEv || card.classList.contains('gsap-entering')) return;
          var rect = card.getBoundingClientRect();
          if (!rect.width || !rect.height) return;
          var normX = Math.max(-1, Math.min(1, (lastEv.clientX - (rect.left + rect.width / 2)) / (rect.width / 2)));
          var normY = Math.max(-1, Math.min(1, (lastEv.clientY - (rect.top + rect.height / 2)) / (rect.height / 2)));
          card.style.setProperty('--tilt-x', (-normY * maxTilt).toFixed(2) + 'deg');
          card.style.setProperty('--tilt-y', (normX * maxTilt).toFixed(2) + 'deg');
        });
      }, { passive: true });

      card.addEventListener('pointerleave', resetTilt);
      card.addEventListener('pointercancel', resetTilt);
    });
  }

  // 12. Magnetic Button (CTA utama hero & paket unggulan)
  if (canHover && !prefersReducedMotion) {
    var magnetButtons = document.querySelectorAll('[data-magnetic]');
    magnetButtons.forEach(function (btn) {
      var rafId = 0;
      var lastEv = null;

      function resetMagnet() {
        if (rafId) {
          window.cancelAnimationFrame(rafId);
          rafId = 0;
        }
        btn.classList.remove('is-magnet-active');
        btn.style.setProperty('--mag-x', '0px');
        btn.style.setProperty('--mag-y', '0px');
      }

      btn.addEventListener('pointermove', function (ev) {
        if (ev.pointerType !== 'mouse' || btn.disabled) return;
        lastEv = ev;
        btn.classList.add('is-magnet-active');
        if (rafId) return;
        rafId = window.requestAnimationFrame(function () {
          rafId = 0;
          if (!lastEv) return;
          var rect = btn.getBoundingClientRect();
          if (!rect.width || !rect.height) return;
          var relX = Math.max(-1, Math.min(1, (lastEv.clientX - (rect.left + rect.width / 2)) / (rect.width / 2)));
          var relY = Math.max(-1, Math.min(1, (lastEv.clientY - (rect.top + rect.height / 2)) / (rect.height / 2)));
          btn.style.setProperty('--mag-x', (relX * 8).toFixed(1) + 'px');
          btn.style.setProperty('--mag-y', (relY * 6).toFixed(1) + 'px');
        });
      }, { passive: true });

      btn.addEventListener('pointerleave', resetMagnet);
      btn.addEventListener('pointercancel', resetMagnet);
      btn.addEventListener('blur', resetMagnet);
      btn.addEventListener('click', resetMagnet);
    });
  }

  // 13. Custom Cursor (khusus desktop mouse, otomatis tersembunyi di input & slider Before/After)
  if (canHover && !prefersReducedMotion) {
    var cursorDot = document.createElement('div');
    cursorDot.className = 'sf-cursor-dot';
    cursorDot.setAttribute('aria-hidden', 'true');

    var cursorRing = document.createElement('div');
    cursorRing.className = 'sf-cursor-ring';
    cursorRing.setAttribute('data-label', 'Lihat');
    cursorRing.setAttribute('aria-hidden', 'true');

    body.appendChild(cursorDot);
    body.appendChild(cursorRing);

    var cursorActive = false;
    var targetX = -100;
    var targetY = -100;
    var ringX = -100;
    var ringY = -100;
    var cursorRafId = 0;

    function updateCursorState(target) {
      if (!target || !target.closest) return;
      var nativeZone = target.closest('input:not([type="range"]), textarea, select, [contenteditable="true"], .ba-stage, .ba-range');
      if (nativeZone) {
        cursorDot.classList.add('is-hidden');
        cursorRing.classList.add('is-hidden');
        cursorRing.classList.remove('is-hover', 'is-portfolio');
        return;
      }

      cursorDot.classList.remove('is-hidden');
      cursorRing.classList.remove('is-hidden');

      var portfolioZone = target.closest('.portfolio-trigger');
      if (portfolioZone) {
        cursorRing.classList.add('is-portfolio');
        cursorRing.classList.remove('is-hover');
        return;
      }

      cursorRing.classList.remove('is-portfolio');
      var interactive = target.closest('a, button:not(:disabled), [role="tab"], summary');
      cursorRing.classList.toggle('is-hover', Boolean(interactive));
    }

    function tickCursor() {
      ringX += (targetX - ringX) * 0.16;
      ringY += (targetY - ringY) * 0.16;
      cursorRing.style.transform = 'translate3d(' + ringX.toFixed(1) + 'px,' + ringY.toFixed(1) + 'px,0) translate(-50%,-50%)';

      if (Math.abs(targetX - ringX) > 0.15 || Math.abs(targetY - ringY) > 0.15) {
        cursorRafId = window.requestAnimationFrame(tickCursor);
      } else {
        cursorRafId = 0;
        ringX = targetX;
        ringY = targetY;
        cursorRing.style.transform = 'translate3d(' + ringX.toFixed(1) + 'px,' + ringY.toFixed(1) + 'px,0) translate(-50%,-50%)';
      }
    }

    document.addEventListener('pointermove', function (ev) {
      if (ev.pointerType !== 'mouse') return;
      targetX = ev.clientX;
      targetY = ev.clientY;

      if (!cursorActive) {
        cursorActive = true;
        ringX = targetX;
        ringY = targetY;
        body.classList.add('has-custom-cursor');
        cursorDot.classList.add('is-active');
        cursorRing.classList.add('is-active');
      }

      cursorDot.style.transform = 'translate3d(' + targetX.toFixed(1) + 'px,' + targetY.toFixed(1) + 'px,0) translate(-50%,-50%)';
      updateCursorState(ev.target);

      if (!cursorRafId) {
        cursorRafId = window.requestAnimationFrame(tickCursor);
      }
    }, { passive: true });

    document.addEventListener('pointerdown', function (ev) {
      if (ev.pointerType === 'mouse' && cursorActive) {
        cursorRing.classList.add('is-pressed');
      }
    });

    document.addEventListener('pointerup', function () {
      cursorRing.classList.remove('is-pressed');
    });

    root.addEventListener('mouseleave', function () {
      cursorDot.classList.remove('is-active');
      cursorRing.classList.remove('is-active');
      cursorRing.classList.remove('is-pressed');
      cursorActive = false;
    });
  }

  // 14. Interactive Before / After comparison slider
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

  // 15. Lightbox modal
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
    body.classList.add('modal-open');
    syncLenisLock();
  }

  function closeModal(el) {
    if (!el) return;
    el.hidden = true;
    if (!anyModalOpen()) body.classList.remove('modal-open');
    syncLenisLock();
  }

  function renderLightbox(idx) {
    var list = data.lightbox || [];
    if (!list.length) return;
    lbIndex = (idx + list.length) % list.length;
    var item = list[lbIndex];
    if (item.image) {
      lbImage.src = item.image;
    } else {
      lbImage.removeAttribute('src');
    }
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
      var openModals = document.querySelectorAll('.modal:not([hidden])');
      if (openModals.length) {
        openModals.forEach(closeModal);
        return;
      }

      var openDropdown = dropdowns.find(function (dd) { return dd.classList.contains('is-open'); });
      if (openDropdown) {
        var ddToggle = openDropdown.querySelector('.nav-dropdown-toggle');
        var hadFocus = openDropdown.contains(document.activeElement);
        setDropdownOpen(openDropdown, false);
        if (hadFocus && ddToggle) ddToggle.focus();
        return;
      }

      if (navLinks && navLinks.classList.contains('is-open')) {
        setMenuOpen(false);
        if (menuToggle) menuToggle.focus();
      }
    } else if (lightboxModal && !lightboxModal.hidden) {
      if (ev.key === 'ArrowLeft') renderLightbox(lbIndex - 1);
      if (ev.key === 'ArrowRight') renderLightbox(lbIndex + 1);
    }
  });

  // 16. Booking modal & server-backed WhatsApp redirect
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

  // 17. Order tracking form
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
      syncLayout();

      fetch('api/order.php?action=track&code=' + encodeURIComponent(code))
        .then(function (res) { return res.json(); })
        .then(function (json) {
          trackResult.innerHTML = '';
          if (!json || !json.ok || !json.order) {
            trackResult.classList.add('is-error');
            trackResult.textContent = (json && json.message) || 'Pesanan tidak ditemukan.';
            syncLayout();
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
          syncLayout();
        })
        .catch(function () {
          trackResult.classList.add('is-error');
          trackResult.textContent = 'Gagal terhubung ke server. Silakan coba kembali.';
          syncLayout();
        });
    });
  }
})();