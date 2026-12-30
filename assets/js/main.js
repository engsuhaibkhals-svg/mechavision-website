// Mechavision — The Living Eye
(function () {
  var eye = document.getElementById('eye');
  var iris = document.getElementById('iris');
  if (!eye || !iris) return;

  // Open on load
  setTimeout(function () { eye.classList.add('open'); }, 350);

  // Follow the cursor (mouse + touch)
  function look(x, y) {
    var r = eye.getBoundingClientRect();
    var cx = r.left + r.width / 2, cy = r.top + r.height / 2;
    var dx = x - cx, dy = y - cy;
    var maxX = r.width * 0.26, maxY = r.height * 0.22;
    var dist = Math.hypot(dx, dy) || 1;
    var tx = Math.max(-maxX, Math.min(maxX, dx * 0.32));
    var ty = Math.max(-maxY, Math.min(maxY, dy * 0.32));
    var scale = 1 + Math.min(0.12, 60 / dist * 0.05); // pupil dilates when you come close
    iris.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')';
  }
  window.addEventListener('mousemove', function (e) { look(e.clientX, e.clientY); }, { passive: true });
  window.addEventListener('touchmove', function (e) {
    if (e.touches[0]) look(e.touches[0].clientX, e.touches[0].clientY);
  }, { passive: true });

  // Blink like a living eye
  (function blink() {
    setTimeout(function () {
      eye.classList.add('blink');
      setTimeout(function () { eye.classList.remove('blink'); blink(); }, 170);
    }, 2400 + Math.random() * 3200);
  })();

  // Reveal on scroll
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) { if (en.isIntersecting) en.target.classList.add('in'); });
  }, { threshold: 0.12 });
  document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });

  // Mobile menu
  var burger = document.getElementById('burger');
  var links = document.getElementById('navLinks');
  if (burger && links) burger.addEventListener('click', function () { links.classList.toggle('open'); });
})();
