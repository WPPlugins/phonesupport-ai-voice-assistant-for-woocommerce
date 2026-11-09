(function () {
  var btn = document.getElementById("phonesupport-voice-play");
  var sel = document.getElementById("phonesupport-voice");
  if (!btn || !sel) return;
  var audio = new Audio();
  btn.addEventListener("click", function () {
    var src = sel.options[sel.selectedIndex].getAttribute("data-sample");
    if (!src) return;
    audio.pause();
    audio.src = src;
    audio.play();
  });
})();

// Scansione del negozio a blocchi: stima, conferma del negoziante, avanzamento.
(function () {
  var box = document.getElementById("phonesupport-kb-scan");
  if (!box || !window.phonesupportKb || !window.fetch) return;
  var cfg = window.phonesupportKb, t = cfg.i18n;
  var form = box.querySelector("form");
  var panel = box.querySelector(".phonesupport-kb-progress");
  var msg = panel.querySelector(".phonesupport-kb-msg");
  var bar = panel.querySelector("progress");
  var actions = panel.querySelector(".phonesupport-kb-actions");
  var running = false, stopped = false;

  function fmt(s) {
    var a = Array.prototype.slice.call(arguments, 1), i = 0;
    return s.replace(/%(\d)\$s|%s/g, function (_, n) { return n ? a[n - 1] : a[i++]; });
  }
  function num(n) { return Number(n).toLocaleString(document.documentElement.lang || undefined); }
  function dur(sec) {
    if (sec < 50) return t.lessMinute;
    var m = Math.round(sec / 60);
    if (m <= 1) return t.aboutMin;
    if (m < 60) return fmt(t.aboutMins, num(m));
    return fmt(t.aboutHours, Math.floor(m / 60), m % 60);
  }
  function post(data) {
    var body = new URLSearchParams(data);
    body.set("_ajax_nonce", cfg.nonce);
    return fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: body }).then(function (r) {
      return r.json().catch(function () { return { success: false }; });
    }).then(function (j) {
      if (!j || !j.success) throw new Error((j && j.data && j.data.message) || t.error);
      return j.data;
    });
  }
  function button(label, primary, fn) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "button" + (primary ? " button-primary" : "");
    b.textContent = label;
    b.addEventListener("click", fn);
    actions.appendChild(b);
    actions.appendChild(document.createTextNode(" "));
  }
  function reset(text) {
    running = false;
    form.style.display = "";
    bar.hidden = true;
    actions.innerHTML = "";
    msg.textContent = text || "";
    panel.hidden = !text;
  }
  window.addEventListener("beforeunload", function (e) {
    if (running) { e.preventDefault(); e.returnValue = t.leave; return t.leave; }
  });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    form.style.display = "none";
    panel.hidden = false;
    actions.innerHTML = "";
    msg.textContent = t.checking;
    post({ action: "phonesupport_kb_estimate" }).then(function (est) {
      // sito senza WooCommerce: solo pagine e articoli, pochi secondi, si parte subito
      if (est.store === false) return scan(est);
      var text = fmt(t.estimate, num(est.included), dur(est.seconds));
      if (est.products > est.max) text += " " + fmt(t.overMax, num(est.max));
      msg.textContent = text;
      button(t.start, true, function () { scan(est); });
      button(t.cancel, false, function () { reset(); });
    }).catch(function (err) { reset(err.message); });
  });

  function scan(est) {
    running = true;
    stopped = false;
    actions.innerHTML = "";
    button(t.stop, false, function () { stopped = true; });
    bar.hidden = false;
    bar.value = 0;
    msg.textContent = est.store === false ? t.sitePages : t.pages;
    var started = Date.now(), firstProductAt = 0;
    (function step(n) {
      if (stopped) return reset(t.stopped);
      post({ action: "phonesupport_kb_step", sync_id: est.syncId, step: n }).then(function (r) {
        if (r.done) {
          running = false;
          bar.value = 100;
          msg.textContent = t.finishing;
          window.location.href = r.redirect;
          return;
        }
        if (n === 0) firstProductAt = Date.now();
        var total = Math.max(est.included, r.products, 1);
        bar.value = Math.min(99, Math.round((r.products / total) * 100));
        // tempo rimanente dalla velocità reale (prima del primo blocco: la stima iniziale)
        var left = r.products > 0
          ? ((Date.now() - firstProductAt) / r.products) * (total - r.products) / 1000
          : est.seconds - (Date.now() - started) / 1000;
        msg.textContent = fmt(t.progress, num(r.products), num(est.included), dur(Math.max(0, left)));
        step(r.next);
      }).catch(function (err) { reset(err.message || t.error); });
    })(0);
  }
})();
