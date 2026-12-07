(function () {
  var calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var canWatch = 'IntersectionObserver' in window;
  function all(sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); }
  function watch(el, fn, options) {
    if (!canWatch) { fn(true); return; }
    new IntersectionObserver(function (entries) { fn(entries[entries.length - 1].isIntersecting); }, options || { threshold: 0.01 }).observe(el);
  }

  var burger = document.querySelector('.burger'), menu = document.getElementById('menu');
  function setMenu(open) { menu.classList.toggle('is-open', open); burger.setAttribute('aria-expanded', String(open)); burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu'); }
  burger.addEventListener('click', function () { setMenu(!menu.classList.contains('is-open')); });
  menu.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });

  // CSS animations pause while their block is off screen
  all('.scene').forEach(function (el) { watch(el, function (on) { el.classList.toggle('live', on); }); });

  // process: on wide screens the six steps slide sideways as you scroll, with the forklift marking progress
  var trip = document.querySelector('[data-trip]'), track = trip.querySelector('.trip__track');
  var wide = matchMedia('(min-width: 1041px) and (min-height: 660px)');
  function pinTrip() { trip.classList.toggle('is-pinned', wide.matches && !calm); }

  // stacking cards shrink a little as the next one covers them
  var cards = all('.stack__card');

  var top = document.querySelector('.top'), bar = document.querySelector('.progress');
  var links = all('a:not(.btn)', menu);
  var sections = links.map(function (a) { return document.querySelector(a.getAttribute('href')); });
  function onScroll() {
    var max = document.documentElement.scrollHeight - innerHeight, active = 0;
    top.classList.toggle('is-scrolled', scrollY > 10);
    bar.style.transform = 'scaleX(' + (max > 0 ? scrollY / max : 0) + ')';
    sections.forEach(function (s, i) { if (s.getBoundingClientRect().top < innerHeight * 0.35) active = i; });
    links.forEach(function (a, i) { a.classList.toggle('is-active', i === active); });
    if (trip.classList.contains('is-pinned')) {
      var r = trip.getBoundingClientRect(), room = r.height - innerHeight;
      var p = Math.min(1, Math.max(0, (81 - r.top) / (room + 81)));
      trip.style.setProperty('--p', p.toFixed(4));
      trip.style.setProperty('--tx', -p * Math.max(0, track.scrollWidth - trip.clientWidth) + 'px');
    }
    if (!calm) {
      cards.forEach(function (card, i) {
        var next = cards[i + 1];
        if (!next) return;
        var gap = next.getBoundingClientRect().top - card.getBoundingClientRect().top;
        var covered = Math.min(1, Math.max(0, 1 - gap / card.offsetHeight));
        card.style.transform = 'scale(' + (1 - covered * 0.05).toFixed(4) + ')';
      });
    }
  }
  addEventListener('scroll', onScroll, { passive: true });
  addEventListener('resize', function () { pinTrip(); onScroll(); });
  pinTrip();
  onScroll();

  if (canWatch && !calm) {
    var seen = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); seen.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -8% 0px' });
    all('.shead, .about > *, .split > *, .why > li, .dm > li, .faq > details').forEach(function (el) {
      el.style.setProperty('--d', ([].indexOf.call(el.parentNode.children, el) % 4) * 70 + 'ms');
      el.classList.add('rv');
      seen.observe(el);
    });
  }

  // capability strip becomes a marquee; the copy is hidden from screen readers
  if (!calm) {
    var caps = document.querySelector('.caps'), row = caps.querySelector('.caps__track');
    var copy = row.firstElementChild.cloneNode(true);
    copy.setAttribute('aria-hidden', 'true');
    row.appendChild(copy);
    caps.classList.add('is-marquee');
  }

  // about: the infographic walks through its four stages; picking a stage stops the autoplay
  (function () {
    var box = document.querySelector('[data-info]'), tabs = all('[data-go]', box), timer, held = calm;
    function show(i) {
      box.setAttribute('data-step', i);
      tabs.forEach(function (t, n) { if (n === i) t.setAttribute('aria-current', 'step'); else t.removeAttribute('aria-current'); });
    }
    show(calm ? 3 : 0);
    tabs.forEach(function (t, i) { t.addEventListener('click', function () { held = true; clearInterval(timer); show(i); }); });
    watch(box, function (on) {
      clearInterval(timer);
      if (on && !held) timer = setInterval(function () { show((+box.getAttribute('data-step') + 1) % 4); }, 3200);
    });
  })();

  // services: tabbed showcase that advances by itself until someone chooses
  (function () {
    var box = document.querySelector('[data-show]'), tabs = all('[role="tab"]', box), panels = all('[role="tabpanel"]', box), at = 0;
    function show(i) {
      at = i;
      tabs.forEach(function (t, n) { t.setAttribute('aria-selected', String(n === i)); t.tabIndex = n === i ? 0 : -1; });
      panels.forEach(function (p, n) { p.classList.toggle('is-on', n === i); });
    }
    box.classList.add('is-ready');
    if (!calm) box.classList.add('is-auto');
    show(0);
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { box.classList.remove('is-auto'); show(i); });
      t.addEventListener('keydown', function (e) {
        var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        if (!d) return;
        var n = (i + d + tabs.length) % tabs.length;
        box.classList.remove('is-auto'); show(n); tabs[n].focus();
      });
    });
    box.addEventListener('animationend', function (e) { if (e.animationName === 'fill') show((at + 1) % tabs.length); });
  })();

  // industries: open one scene at a time
  (function () {
    var items = all('[data-ind] > li');
    function open(item) {
      items.forEach(function (li) {
        li.classList.toggle('is-open', li === item);
        li.querySelector('.ind__tab').setAttribute('aria-expanded', String(li === item));
      });
    }
    items.forEach(function (li) { li.querySelector('.ind__tab').addEventListener('click', function () { open(li); }); });
  })();

  // buyers radar: lights up one buyer type at a time
  (function () {
    var box = document.querySelector('[data-radar]'), picks = all('.hunt button', box), blips = all('.blip', box), at = 0, timer, held = calm;
    function show(i) {
      at = i;
      picks.forEach(function (b, n) { b.classList.toggle('is-on', n === i); });
      blips.forEach(function (b, n) { b.classList.toggle('is-on', n === i); });
    }
    picks.forEach(function (b, i) { b.addEventListener('click', function () { held = true; clearInterval(timer); show(i); }); });
    watch(box, function (on) {
      clearInterval(timer);
      if (on && !held) timer = setInterval(function () { show((at + 1) % picks.length); }, 1700);
    });
  })();

  // cards tilt towards the pointer, with a soft spotlight
  if (!calm && matchMedia('(hover: hover) and (pointer: fine)').matches) {
    all('[data-tilt]').forEach(function (card) {
      card.addEventListener('pointermove', function (e) {
        var r = card.getBoundingClientRect(), x = e.clientX - r.left, y = e.clientY - r.top;
        card.style.setProperty('--mx', x + 'px');
        card.style.setProperty('--my', y + 'px');
        card.style.transform = 'perspective(900px) rotateX(' + ((0.5 - y / r.height) * 5).toFixed(2) + 'deg) rotateY(' + ((x / r.width - 0.5) * 5).toFixed(2) + 'deg)';
      });
      card.addEventListener('pointerleave', function () { card.style.transform = ''; });
    });
  }

  // videos have no control bar: they play while on screen, and a click or tap pauses them
  all('video').forEach(function (video) {
    var held = calm;
    video.addEventListener('click', function () {
      held = !video.paused;
      if (held) video.pause(); else video.play().catch(function () {});
    });
    if (canWatch) watch(video, function (on) { if (!on) video.pause(); else if (!held) video.play().catch(function () {}); });
  });

  var FAIL = 'We could not send your message. Please call or WhatsApp +91 95022 90703.';
  var form = document.getElementById('contact-form');
  function say(ok, text) { var el = form.querySelector('.form__status'); el.className = 'form__status ' + (ok ? 'ok' : 'bad'); el.textContent = text; }

  // four short steps instead of one long list (without JavaScript every field shows at once)
  var stages = form.querySelectorAll('.stage'), marks = form.querySelectorAll('.tracker li');
  var back = form.querySelector('[data-back]'), next = form.querySelector('[data-next]'), send = form.querySelector('[data-send]');
  var step = 0;
  function show(i, move) {
    step = i;
    stages.forEach(function (s, n) { s.hidden = n !== i; });
    marks.forEach(function (m, n) { m.classList.toggle('is-done', n <= i); });
    back.hidden = i === 0;
    next.hidden = i === stages.length - 1;
    send.hidden = !next.hidden;
    if (move) { form.scrollIntoView({ block: 'start' }); stages[i].querySelector('input, textarea').focus({ preventScroll: true }); }
  }
  // tick-box groups need at least one choice
  function checkGroups() {
    form.querySelectorAll('.choices--multi').forEach(function (g) {
      g.querySelector('input').setCustomValidity(g.querySelector('input:checked') ? '' : 'Please select at least one option.');
    });
  }
  function valid() {
    checkGroups();
    var bad = [].find.call(stages[step].querySelectorAll('input, textarea'), function (el) { return !el.checkValidity(); });
    if (bad) bad.reportValidity();
    return !bad;
  }
  form.classList.add('is-wizard');
  show(0);
  checkGroups();
  form.addEventListener('change', checkGroups);
  back.addEventListener('click', function () { show(step - 1, true); });
  next.addEventListener('click', function () { if (valid()) show(step + 1, true); });
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && step < stages.length - 1) { e.preventDefault(); next.click(); }
  });

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (!valid()) return;
    var data = {};
    new FormData(form).forEach(function (v, k) {
      if (k === '_next') return;
      k = k.replace('[]', '');
      data[k] = data[k] ? data[k] + ', ' + v : v;
    });
    send.disabled = true;
    fetch(form.getAttribute('action'), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(data) })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) { say(false, res.message || FAIL); return; }
        form.reset(); checkGroups(); show(0); say(true, 'Thank you. Our team will contact you shortly.');
      })
      .catch(function () { say(false, FAIL); })
      .then(function () { send.disabled = false; });
  });
  if (/[?&]sent=1/.test(location.search)) say(true, 'Thank you. Our team will contact you shortly.');
})();
