/* PhoneSupport widget – chiamata vocale con l'assistente AI tramite relay PhoneSupport.
 * Due modi di caricarlo:
 *  - plugin WordPress: la configurazione arriva da window.phonesupportConfig;
 *  - snippet su qualsiasi sito: <script src="https://api.phonesupport.app/widget.js" data-site="ps_site_…" async>
 *    legge la configurazione dal servizio (solo dai domini autorizzati nel pannello) e carica widget.css. */
(function () {
  "use strict";
  if (!window.WebSocket || !navigator.mediaDevices) return;
  if (window.phonesupportConfig) return boot(window.phonesupportConfig);

  var script = document.currentScript;
  var siteKey = script && script.getAttribute("data-site");
  if (!siteKey || window.__phonesupportLoaded) return;
  window.__phonesupportLoaded = true;
  var api = new URL(script.src, location.href).origin;
  // Lingua dei testi del widget: data-lang dello snippet, altrimenti la lingua della pagina.
  var pageLang = (script.getAttribute("data-lang") || document.documentElement.lang || "").slice(0, 2).toLowerCase();
  fetch(api + "/v1/public/sites/" + encodeURIComponent(siteKey) + "/config" + (pageLang ? "?lang=" + encodeURIComponent(pageLang) : ""), { credentials: "omit" })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (c) {
      if (!c || !c.canCall) return;
      var css = document.createElement("link");
      css.rel = "stylesheet";
      css.href = api + "/widget.css";
      document.head.appendChild(css);
      c.nonce = "";
      // sottotitolo e riga per scrivere una parola durante la chiamata
      c.text = true;
      // negozio Shopify: il carrello a voce usa /cart/add.js (se il negoziante l'ha lasciato attivo)
      c.shopifyCart = !!c.cart;
      var go = function () { boot(c); };
      if (document.body) go(); else document.addEventListener("DOMContentLoaded", go);
    })
    .catch(function () {});

  function boot(cfg) {

  var RATE = 24000; // pcm_24000 in entrata e in uscita
  var FRAME = 480; // 20 ms a 24 kHz (il servizio vocale accetta max 40 ms per blocco)

  // AudioWorklet: ricampiona l'input del microfono a 24 kHz e invia frame Int16 da 20 ms.
  var WORKLET = [
    "class PhoneSupportCapture extends AudioWorkletProcessor {",
    "  constructor(){super();this.ratio=sampleRate/" + RATE + ";this.pos=0;this.buf=new Int16Array(" + FRAME + ");this.n=0;this.prev=0;}",
    "  process(inputs){",
    "    var ch=inputs[0]&&inputs[0][0]; if(!ch) return true;",
    "    while(this.pos<ch.length){",
    "      var i=Math.floor(this.pos), f=this.pos-i;",
    "      var a=i===0?this.prev:ch[i-1], b=ch[i];",
    "      var s=a+(b-a)*f; s=Math.max(-1,Math.min(1,s));",
    "      this.buf[this.n++]=s<0?s*0x8000:s*0x7fff;",
    "      if(this.n===" + FRAME + "){this.port.postMessage(this.buf.buffer,[this.buf.buffer]);this.buf=new Int16Array(" + FRAME + ");this.n=0;}",
    "      this.pos+=this.ratio;",
    "    }",
    "    this.pos-=ch.length; this.prev=ch[ch.length-1];",
    "    return true;",
    "  }",
    "}",
    "registerProcessor('phonesupport-capture', PhoneSupportCapture);",
  ].join("\n");

  function b64FromBuffer(buf) {
    var bytes = new Uint8Array(buf), s = "";
    for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
    return btoa(s);
  }
  function int16FromB64(b64) {
    var bin = atob(b64), bytes = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return new Int16Array(bytes.buffer, 0, bytes.length >> 1);
  }

  // ------------------------------------------------------------------ UI
  var root = document.createElement("div");
  root.className = "phonesupport phonesupport--" + (cfg.position === "left" ? "left" : "right");
  root.style.setProperty("--phonesupport-color", cfg.color || "#2563eb");
  root.innerHTML =
    '<div class="phonesupport__panel" hidden role="dialog" aria-live="polite">' +
    '  <div class="phonesupport__orb" aria-hidden="true"></div>' +
    '  <p class="phonesupport__status"></p>' +
    '  <p class="phonesupport__caption" hidden></p>' +
    '  <button type="button" class="phonesupport__text-open" hidden></button>' +
    '  <form class="phonesupport__text" hidden novalidate>' +
    '    <div class="phonesupport__recap-row"><input type="text" maxlength="200" autocomplete="off" enterkeyhint="send"><button type="submit"></button></div>' +
    '    <p class="phonesupport__text-msg" role="status"></p>' +
    "  </form>" +
    '  <p class="phonesupport__navnote" hidden></p>' +
    '  <ul class="phonesupport__links" hidden></ul>' +
    '  <button type="button" class="phonesupport__hangup"></button>' +
    '  <button type="button" class="phonesupport__recap-open" hidden></button>' +
    '  <button type="button" class="phonesupport__recap-open phonesupport__contact-open" hidden></button>' +
    '  <form class="phonesupport__recap" hidden novalidate>' +
    '    <p class="phonesupport__recap-title"></p>' +
    '    <p class="phonesupport__recap-hint"></p>' +
    '    <div class="phonesupport__recap-row"><input type="email" autocomplete="email" inputmode="email" required>' +
    '    <button type="submit"></button></div>' +
    '    <p class="phonesupport__recap-msg" role="status"></p>' +
    '    <p class="phonesupport__recap-privacy"></p>' +
    "  </form>" +
    '  <form class="phonesupport__recap phonesupport__order" hidden novalidate>' +
    '    <p class="phonesupport__recap-title"></p>' +
    '    <p class="phonesupport__recap-hint"></p>' +
    '    <div class="phonesupport__recap-row phonesupport__order-row"><input type="text" name="number" autocomplete="off" required></div>' +
    '    <div class="phonesupport__recap-row"><input type="email" name="email" autocomplete="email" inputmode="email" required>' +
    '    <button type="submit"></button></div>' +
    '    <p class="phonesupport__recap-msg" role="status"></p>' +
    '    <p class="phonesupport__recap-privacy"></p>' +
    "  </form>" +
    '  <form class="phonesupport__recap phonesupport__contact" hidden novalidate>' +
    '    <p class="phonesupport__recap-title"></p>' +
    '    <p class="phonesupport__recap-hint"></p>' +
    '    <div class="phonesupport__recap-row phonesupport__order-row"><input type="text" name="name" autocomplete="name" maxlength="100"></div>' +
    '    <div class="phonesupport__recap-row phonesupport__order-row"><input type="tel" name="phone" autocomplete="tel" inputmode="tel" maxlength="40"></div>' +
    '    <div class="phonesupport__recap-row phonesupport__order-row"><input type="email" name="email" autocomplete="email" inputmode="email" maxlength="254"></div>' +
    '    <div class="phonesupport__recap-row phonesupport__order-row"><textarea name="message" rows="3" maxlength="1000"></textarea></div>' +
    '    <div class="phonesupport__recap-row phonesupport__contact-send"><button type="submit"></button></div>' +
    '    <p class="phonesupport__recap-msg" role="status"></p>' +
    '    <p class="phonesupport__recap-privacy"></p>' +
    "  </form>" +
    '  <button type="button" class="phonesupport__close" hidden></button>' +
    '  <p class="phonesupport__notice"></p>' +
    "</div>" +
    '<button type="button" class="phonesupport__fab" aria-label=""><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 15a3 3 0 0 0 3-3V6a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3Zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-2.08A7 7 0 0 0 19 12h-2Z"/></svg><span></span></button>';
  document.body.appendChild(root);

  var fab = root.querySelector(".phonesupport__fab");
  var panel = root.querySelector(".phonesupport__panel");
  var statusEl = root.querySelector(".phonesupport__status");
  var navNote = root.querySelector(".phonesupport__navnote");
  // ------------------------------------------------------------------ testo durante la chiamata
  // Sottotitolo: l'ultima frase dell'assistente, da rileggere (prezzi, orari, nomi). Riga per scrivere una parola che a
  // voce non si capisce (nomi, codici, indirizzi): arriva all'assistente nella stessa chiamata, che risponde a voce.
  var textOn = !!cfg.text;
  var captionEl = root.querySelector(".phonesupport__caption");
  var textOpenBtn = root.querySelector(".phonesupport__text-open");
  var textForm = root.querySelector(".phonesupport__text");
  var textInput = textForm.querySelector("input");
  var textMsg = textForm.querySelector(".phonesupport__text-msg");
  var ti = cfg.i18n || {};
  captionEl.setAttribute("aria-label", ti.captionLabel || "");
  textOpenBtn.textContent = ti.textOpen || "Type here";
  textInput.placeholder = ti.textPlaceholder || "";
  textInput.setAttribute("aria-label", ti.textPlaceholder || ti.textOpen || "");
  textForm.querySelector("button").textContent = ti.textSend || ti.recapSend || "Send";
  function textReset() {
    captionEl.hidden = true;
    captionEl.textContent = "";
    textOpenBtn.hidden = true;
    textForm.hidden = true;
    textInput.value = "";
    textMsg.textContent = "";
  }
  function textShow() {
    if (!textOn || !call) return;
    textOpenBtn.hidden = true;
    textForm.hidden = false;
    try { textInput.focus({ preventScroll: true }); } catch (e) {}
  }
  /** testo di quello che l'assistente sta dicendo: una frase nuova sostituisce la precedente */
  function captionAdd(c, text) {
    if (!textOn || !text) return;
    if (c.captionNew) { c.caption = ""; c.captionNew = false; }
    // le frasi arrivano a pezzi: dopo un punto, una nuova frase che inizia con la maiuscola vuole lo spazio
    if (/[.!?…]$/.test(c.caption) && /^[A-ZÀ-ÖØ-Þ¿¡]/.test(text)) text = " " + text;
    c.caption += text;
    captionEl.textContent = c.caption.trim();
    captionEl.hidden = !captionEl.textContent;
  }
  textOpenBtn.addEventListener("click", textShow);
  textForm.addEventListener("submit", function (ev) {
    ev.preventDefault();
    var c = call;
    var v = textInput.value.replace(/\s+/g, " ").trim().slice(0, 200);
    if (!v || !c || !c.live || !c.ws || c.ws.readyState !== 1) return;
    c.ws.send(JSON.stringify({ type: "text_message", text: v }));
    textInput.value = "";
    textMsg.textContent = (ti.textSent || "%s").replace("%s", v);
  });
  navNote.textContent = (cfg.i18n && cfg.i18n.navNote) || "";
  var hangupBtn = root.querySelector(".phonesupport__hangup");
  fab.querySelector("span").textContent = cfg.i18n.label;
  fab.setAttribute("aria-label", cfg.i18n.label);
  // ------------------------------------------------------------------ riprendi la conversazione
  // Le ultime battute firmate dal server restano nella memoria di questa scheda: se il visitatore cambia pagina,
  // il pulsante diventa "Riprendi la conversazione" e la nuova chiamata riparte da lì (per 10 minuti).
  var RESUME_KEY = "phonesupport_resume";
  var RESUME_MAX_AGE = 10 * 60 * 1000;
  var keepResume = false;
  function resumeLoad() {
    try {
      var r = JSON.parse(sessionStorage.getItem(RESUME_KEY) || "null");
      if (r && r.blob && Date.now() - r.at < RESUME_MAX_AGE) return r;
      sessionStorage.removeItem(RESUME_KEY);
    } catch (e) {}
    return null;
  }
  function resumeSave(blob) { try { sessionStorage.setItem(RESUME_KEY, JSON.stringify({ blob: blob, at: Date.now() })); } catch (e) {} }
  function resumeClear() { try { sessionStorage.removeItem(RESUME_KEY); } catch (e) {} }
  function fabLabel() {
    var txt = resumeLoad() && cfg.i18n.resume ? cfg.i18n.resume : cfg.i18n.label;
    fab.querySelector("span").textContent = txt;
    fab.setAttribute("aria-label", txt);
  }
  fabLabel();
  hangupBtn.textContent = cfg.i18n.hangup;
  // Trasparenza (AI Act / GDPR): l'utente sa che parla con un'AI.
  var notice = root.querySelector(".phonesupport__notice");
  notice.textContent = cfg.i18n.aiNotice + " ";
  if (cfg.privacy) {
    var a = document.createElement("a");
    a.href = cfg.privacy;
    a.target = "_blank";
    a.rel = "noopener";
    a.textContent = cfg.i18n.privacyLink;
    notice.appendChild(a);
  }

  // ------------------------------------------------------------------ riepilogo via email
  // Il visitatore sceglie: scrive l'email nel campo oppure la detta all'assistente (che la scrive qui per conferma).
  var recapOpenBtn = root.querySelector(".phonesupport__recap-open");
  var recapForm = root.querySelector(".phonesupport__recap");
  var recapInput = recapForm.querySelector("input");
  var recapMsg = root.querySelector(".phonesupport__recap-msg");
  var closeBtn = root.querySelector(".phonesupport__close");
  var t = cfg.i18n;
  recapOpenBtn.textContent = t.recapOpen || "";
  recapForm.querySelector(".phonesupport__recap-title").textContent = t.recapTitle || "";
  recapForm.querySelector(".phonesupport__recap-hint").textContent = t.recapHint || "";
  recapForm.querySelector(".phonesupport__recap-privacy").textContent = t.recapPrivacy || "";
  recapForm.querySelector("button").textContent = t.recapSend || "";
  recapInput.placeholder = t.recapPlaceholder || "";
  closeBtn.textContent = t.close || "×";
  var recap = null; // { callId, token, url, email, ws }

  function recapReset() {
    recap = null;
    recapOpenBtn.hidden = true;
    recapForm.hidden = true;
    closeBtn.hidden = true;
    recapInput.value = "";
    recapMsg.textContent = "";
  }
  function recapShow() {
    if (!recap) return;
    recapOpenBtn.hidden = true;
    recapForm.hidden = false;
  }
  function recapSaved(email, source) {
    if (!recap) return;
    recap.email = email;
    recapShow();
    recapInput.value = email;
    recapMsg.textContent = (source === "voice" ? t.recapHeard : t.recapSaved).replace("%s", email);
  }
  function recapError(reason) {
    recapMsg.textContent = reason === "limit_reached" ? t.recapLimit : reason === "expired" ? t.recapExpired : t.recapInvalid;
  }
  recapOpenBtn.addEventListener("click", recapShow);
  recapForm.addEventListener("submit", function (ev) {
    ev.preventDefault();
    if (!recap) return;
    var email = recapInput.value.trim();
    if (!recapInput.checkValidity() || !email) return recapError("invalid_email");
    if (recap.ws && recap.ws.readyState === 1) {
      recap.ws.send(JSON.stringify({ type: "recap_email", email: email }));
      return;
    }
    // Chiamata già terminata: l'email si può ancora indicare per qualche minuto.
    fetch(recap.url, {
      method: "POST",
      headers: { "Content-Type": "text/plain" },
      body: JSON.stringify({ callId: recap.callId, token: recap.token, email: email }),
    })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (r) {
        if (!r.ok) return recapError(r.j && r.j.error);
        recapSaved(r.j.email, "form");
        recapMsg.textContent = t.recapSaved.replace("%s", r.j.email);
      })
      .catch(function () { recapError("invalid_email"); });
  });
  // ------------------------------------------------------------------ richiesta di contatto
  // Il visitatore scrive nome, telefono, email e motivo nel modulo, oppure li detta all'assistente (che li scrive qui
  // per conferma). Il sito riceve la richiesta via email poco dopo la fine della chiamata.
  var contactOpenBtn = root.querySelector(".phonesupport__contact-open");
  var contactForm = root.querySelector(".phonesupport__contact");
  var cName = contactForm.querySelector('input[name="name"]');
  var cPhone = contactForm.querySelector('input[name="phone"]');
  var cEmail = contactForm.querySelector('input[name="email"]');
  var cMessage = contactForm.querySelector('textarea[name="message"]');
  var contactBtn = contactForm.querySelector("button");
  var contactMsg = contactForm.querySelector(".phonesupport__recap-msg");
  contactOpenBtn.textContent = t.contactOpen || "";
  contactForm.querySelector(".phonesupport__recap-title").textContent = t.contactTitle || "";
  contactForm.querySelector(".phonesupport__recap-hint").textContent = t.contactHint || "";
  contactForm.querySelector(".phonesupport__recap-privacy").textContent = t.contactPrivacy || "";
  contactBtn.textContent = t.contactSend || "";
  [[cName, t.contactName], [cPhone, t.contactPhone], [cEmail, t.contactEmail], [cMessage, t.contactMessage]].forEach(function (f) {
    f[0].placeholder = f[1] || "";
    f[0].setAttribute("aria-label", f[1] || "");
  });
  var contact = null; // { callId, token, url, ws, saved }

  function contactReset() {
    contact = null;
    contactOpenBtn.hidden = true;
    contactForm.hidden = true;
    cName.value = cPhone.value = cEmail.value = cMessage.value = "";
    contactMsg.textContent = "";
    contactBtn.disabled = false;
  }
  function contactShow() {
    if (!contact) return;
    contactOpenBtn.hidden = true;
    contactForm.hidden = false;
  }
  function contactSaved(d, source) {
    if (!contact) return;
    contact.saved = true;
    contactShow();
    cName.value = d.name || "";
    cPhone.value = d.phone || "";
    cEmail.value = d.email || "";
    cMessage.value = d.message || "";
    contactMsg.textContent = source === "voice" ? t.contactHeard || "" : t.contactSaved || "";
  }
  function contactError(reason) {
    contactMsg.textContent =
      reason === "missing_contact" ? t.contactMissing
      : reason === "invalid_phone" ? t.contactInvalidPhone
      : reason === "invalid_email" ? t.recapInvalid
      : reason === "expired" ? t.contactExpired
      : t.contactLimit;
  }
  contactOpenBtn.addEventListener("click", contactShow);
  contactForm.addEventListener("submit", function (ev) {
    ev.preventDefault();
    if (!contact) return;
    var d = { name: cName.value.trim(), phone: cPhone.value.trim(), email: cEmail.value.trim(), message: cMessage.value.trim() };
    if (!d.phone && !d.email) return contactError("missing_contact");
    if (d.email && !cEmail.checkValidity()) return contactError("invalid_email");
    if (contact.ws && contact.ws.readyState === 1) {
      contact.ws.send(JSON.stringify({ type: "contact_request", name: d.name, phone: d.phone, email: d.email, message: d.message }));
      return;
    }
    // Chiamata già terminata: il modulo si può ancora inviare per qualche minuto.
    contactBtn.disabled = true;
    d.callId = contact.callId;
    d.token = contact.token;
    fetch(contact.url, { method: "POST", headers: { "Content-Type": "text/plain" }, body: JSON.stringify(d) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (r) {
        if (!r.ok) return contactError(r.j && r.j.error);
        contactSaved(r.j, "form");
      })
      .catch(function () { contactError("limit_reached"); })
      .then(function () { contactBtn.disabled = false; });
  });
  // Verifica dell'ordine (solo plugin WordPress, visitatore non collegato): numero + email li controlla il sito,
  // che poi passa all'assistente solo l'ordine corrispondente.
  var orderForm = root.querySelector(".phonesupport__order");
  var orderNum = orderForm.querySelector('input[name="number"]');
  var orderEmail = orderForm.querySelector('input[name="email"]');
  var orderBtn = orderForm.querySelector("button");
  var orderMsg = orderForm.querySelector(".phonesupport__recap-msg");
  orderForm.querySelector(".phonesupport__recap-title").textContent = t.orderTitle || "";
  orderForm.querySelector(".phonesupport__recap-hint").textContent = t.orderHint || "";
  orderForm.querySelector(".phonesupport__recap-privacy").textContent = t.orderPrivacy || "";
  orderBtn.textContent = t.orderSend || "";
  orderNum.placeholder = t.orderNumber || "";
  orderEmail.placeholder = t.orderEmail || "";
  orderNum.setAttribute("aria-label", t.orderNumber || "");
  orderEmail.setAttribute("aria-label", t.orderEmail || "");
  var lookup = null; // { token }
  function orderReset() {
    lookup = null;
    orderForm.hidden = true;
    orderNum.value = "";
    orderEmail.value = "";
    orderMsg.textContent = "";
    orderBtn.disabled = false;
  }
  function orderResult(reason) {
    if (lookup && lookup.ws && lookup.ws.readyState === 1) lookup.ws.send(JSON.stringify({ type: "order_result", found: false, reason: reason }));
  }
  orderForm.addEventListener("submit", function (ev) {
    ev.preventDefault();
    if (!lookup || !cfg.lookupUrl) return;
    var number = orderNum.value.trim(), email = orderEmail.value.trim();
    if (!number || !email || !orderEmail.checkValidity()) { orderMsg.textContent = t.orderNotFound || ""; return; }
    orderBtn.disabled = true;
    fetch(cfg.lookupUrl, {
      method: "POST",
      credentials: "omit",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ token: lookup.token, number: number, email: email }),
    })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, j: j }; }); })
      .then(function (r) {
        var found = r.status === 200 && r.j && r.j.found;
        if (found) orderMsg.textContent = (t.orderFound || "").replace("%s", r.j.number || number);
        else if (r.status === 429) orderMsg.textContent = t.orderLimit || "";
        else if (r.status === 410) orderMsg.textContent = t.orderExpired || "";
        else orderMsg.textContent = t.orderNotFound || "";
        // l'assistente non vede il widget: se la verifica non è riuscita glielo diciamo (se è riuscita lo avvisa il server)
        if (!found) orderResult(r.status === 429 ? "limit" : r.status === 410 ? "expired" : "not_found");
      })
      .catch(function () { orderMsg.textContent = t.orderNotFound || ""; orderResult("not_found"); })
      .then(function () { orderBtn.disabled = false; });
  });
  closeBtn.addEventListener("click", function () {
    recapReset();
    contactReset();
    linksReset();
    if (!call) { panel.hidden = true; fab.hidden = false; setState("idle"); }
  });

  // ------------------------------------------------------------------ link citati dall'assistente
  // Prodotti, categorie e pagine di cui parla l'assistente: si aprono in una nuova scheda, così la chiamata continua.
  var linksEl = root.querySelector(".phonesupport__links");
  linksEl.setAttribute("aria-label", t.linksLabel || "");
  function addLink(title, url) {
    if (!/^https?:\/\//i.test(url || "")) return;
    var items = linksEl.querySelectorAll("a");
    for (var i = 0; i < items.length; i++) if (items[i].href === url) return;
    var li = document.createElement("li");
    var a = document.createElement("a");
    a.href = url;
    a.target = "_blank";
    a.rel = "noopener";
    a.textContent = title || url;
    li.appendChild(a);
    linksEl.appendChild(li);
    while (linksEl.children.length > 5) linksEl.removeChild(linksEl.firstChild);
    linksEl.hidden = false;
  }
  // ------------------------------------------------------------------ carrello (WooCommerce Store API)
  // L'assistente chiede di aggiungere un prodotto: lo cerchiamo e lo aggiungiamo al carrello di questo browser,
  // poi rimandiamo l'esito al relay. Il pagamento resta sempre al visitatore.
  function storeGet(path) {
    return fetch(cfg.storeApi + path, { credentials: "same-origin", headers: { Accept: "application/json" } });
  }
  function slugOf(url) {
    try {
      var parts = new URL(url, location.href).pathname.split("/").filter(Boolean);
      return parts.length ? decodeURIComponent(parts[parts.length - 1]) : "";
    } catch (e) { return ""; }
  }
  function norm(x) { return String(x || "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").trim(); }
  async function findProduct(name, url) {
    var slug = url ? slugOf(url) : "";
    if (slug) {
      var r = await storeGet("products?slug=" + encodeURIComponent(slug));
      var list = r.ok ? await r.json() : [];
      if (Array.isArray(list) && list.length) return list[0];
    }
    var r2 = await storeGet("products?per_page=10&search=" + encodeURIComponent(name));
    var found = r2.ok ? await r2.json() : [];
    if (!Array.isArray(found) || !found.length) return null;
    for (var i = 0; i < found.length; i++) if (norm(found[i].name) === norm(name)) return found[i];
    return found[0];
  }
  // Valore di un'opzione detto dal visitatore ("taglia M, blu"): stessa parola, oppure stessa radice per le parole
  // di almeno 4 lettere ("rossa" -> "Rosso").
  function variantMatcher(variant) {
    var said = " " + norm(variant).replace(/[^a-z0-9]+/g, " ") + " ";
    var words = said.trim().split(" ");
    return function (term) {
      var w = norm(term).replace(/[^a-z0-9]+/g, " ").trim();
      if (!w) return false;
      if (said.indexOf(" " + w + " ") >= 0) return true;
      if (w.indexOf(" ") >= 0 || w.length < 4) return false;
      var stem = w.slice(0, -1);
      return words.some(function (x) { return x.length >= 4 && x.slice(0, stem.length) === stem && Math.abs(x.length - w.length) <= 1; });
    };
  }
  // testo semplice da un messaggio HTML del negozio (senza tag ed entità)
  function plainText(html) {
    var tx = document.createElement("textarea");
    tx.innerHTML = html ? String(html).replace(/<[^>]+>/g, "") : "";
    return tx.value;
  }
  // Variante detta dal visitatore -> variazione WooCommerce, confrontando i valori degli attributi.
  function pickVariation(p, variant) {
    var attrs = (p.attributes || []).filter(function (a) { return a.has_variations; });
    var options = attrs.map(function (a) { return { name: a.name, values: (a.terms || []).map(function (t) { return t.name; }) }; });
    if (!attrs.length || !variant) return { options: options };
    var matches = variantMatcher(variant);
    var chosen = {}, choices = [];
    for (var i = 0; i < attrs.length; i++) {
      var best = null;
      (attrs[i].terms || []).forEach(function (t) {
        if (matches(t.name) && (!best || t.name.length > best.name.length)) best = t;
      });
      if (!best) return { options: options };
      chosen[norm(attrs[i].name)] = [norm(best.slug), norm(best.name), best.name];
      // scelta da mandare a WooCommerce: serve per gli attributi impostati su "Qualsiasi" nella variazione
      choices.push({ attribute: attrs[i].taxonomy || attrs[i].name, value: attrs[i].taxonomy ? best.slug : best.name });
    }
    var vars = p.variations || [];
    for (var j = 0; j < vars.length; j++) {
      var ok = (vars[j].attributes || []).every(function (a) {
        var want = chosen[norm(a.name)];
        return !a.value || !want || want.indexOf(norm(a.value)) >= 0;
      });
      if (ok) return { id: vars[j].id, choices: choices, label: Object.keys(chosen).map(function (k) { return chosen[k][2]; }).join(", ") };
    }
    return { options: options, none: true };
  }
  // ------------------------------------------------------------------ carrello sui negozi Shopify (snippet)
  // Stesse risposte della versione WooCommerce, con le API pubbliche del negozio: ricerca, /products/<handle>.js
  // e /cart/add.js, dal browser del visitatore (il suo carrello, i suoi cookie).
  function shopRoot() {
    var S = window.Shopify;
    if (!cfg.shopifyCart || !S || !S.shop) return "";
    var root = (S.routes && S.routes.root) || "/";
    return root.charAt(root.length - 1) === "/" ? root : root + "/";
  }
  function shopGet(path) {
    return fetch(shopRoot() + path, { credentials: "same-origin", headers: { Accept: "application/json" } });
  }
  // JSON di una risposta del negozio, null se non lo è (pagina di verifica, errore HTML del tema…)
  async function shopJson(r) {
    if (!r.ok) return null;
    try { return JSON.parse(await r.text()); } catch (e) { return null; }
  }
  function shopHandle(url) {
    try {
      var m = new URL(url, location.href).pathname.match(/\/products\/([^\/]+)/);
      return m ? decodeURIComponent(m[1]) : "";
    } catch (e) { return ""; }
  }
  async function shopFind(name, url) {
    var handle = url ? shopHandle(url) : "";
    if (!handle) {
      var r = await shopGet("search/suggest.json?q=" + encodeURIComponent(name) + "&resources[type]=product&resources[limit]=10");
      var j = await shopJson(r);
      var list = (j && j.resources && j.resources.results && j.resources.results.products) || [];
      if (!list.length) return null;
      var best = list[0];
      for (var i = 0; i < list.length; i++) if (norm(list[i].title) === norm(name)) { best = list[i]; break; }
      handle = best.handle || shopHandle(best.url || "");
      if (!handle) return null;
    }
    var r2 = await shopGet("products/" + encodeURIComponent(handle) + ".js");
    return shopJson(r2);
  }
  // Variante detta dal visitatore -> variante Shopify (option1..option3). Le opzioni con un solo valore valgono da sole.
  function shopPick(p, variant) {
    var vars = p.variants || [];
    var opts = (p.options || []).map(function (o, i) {
      var name = typeof o === "string" ? o : (o && o.name) || "";
      var values = o && typeof o === "object" && Array.isArray(o.values) ? o.values : [];
      if (!values.length) vars.forEach(function (v) { var x = v["option" + (i + 1)]; if (x && values.indexOf(x) < 0) values.push(x); });
      return { name: name, values: values };
    });
    if (vars.length <= 1) return { variant: vars[0], label: "" };
    var ask = opts.filter(function (o) { return o.values.length > 1; });
    if (!variant) return { options: ask };
    var matches = variantMatcher(variant);
    var chosen = [], labels = [];
    for (var i = 0; i < opts.length; i++) {
      if (opts[i].values.length === 1) { chosen.push(opts[i].values[0]); continue; }
      var best = null;
      opts[i].values.forEach(function (v) { if (matches(v) && (!best || v.length > best.length)) best = v; });
      if (!best) return { options: ask };
      chosen.push(best);
      labels.push(best);
    }
    for (var j = 0; j < vars.length; j++) {
      var ok = chosen.every(function (c, k) { return vars[j]["option" + (k + 1)] === c; });
      if (ok) return { variant: vars[j], label: labels.join(", ") };
    }
    return { options: ask, none: true };
  }
  async function shopifyCartAdd(m) {
    var p = await shopFind(m.name, m.url);
    if (!p || !p.variants) return { status: "not_found", name: m.name };
    if (p.available === false) return { status: "out_of_stock", name: p.title };
    var v = shopPick(p, m.variant);
    if (!v.variant) return { status: "needs_options", name: p.title, options: v.options, unavailableCombo: !!v.none };
    var title = (p.title || m.name) + (v.label ? " (" + v.label + ")" : "");
    if (v.variant.available === false) return { status: "out_of_stock", name: title };
    var res = await fetch(shopRoot() + "cart/add.js", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
      body: JSON.stringify({ items: [{ id: v.variant.id, quantity: m.quantity }] }),
    });
    var j = await res.json().catch(function () { return {}; });
    if (!res.ok) return { status: "error", name: title, message: plainText(j && (j.description || j.message)) };
    // molti temi aggiornano il mini-carrello con questi eventi
    ["cart:refresh", "cart:updated"].forEach(function (ev) {
      try { document.dispatchEvent(new CustomEvent(ev, { bubbles: true })); } catch (e) {}
    });
    // indirizzo completo: i link del widget accettano solo http(s)
    addLink(t.cartView || "Cart", new URL(shopRoot() + "cart", location.href).href);
    return { status: "added", name: title, quantity: m.quantity };
  }

  async function cartAdd(m) {
    if (!cfg.storeApi && shopRoot()) return shopifyCartAdd(m);
    if (!cfg.storeApi) return { status: "unavailable", name: m.name };
    var p = await findProduct(m.name, m.url);
    if (!p) return { status: "not_found", name: m.name };
    if (p.is_purchasable === false || (p.type && ["simple", "variable", "variation"].indexOf(p.type) < 0)) return { status: "unavailable", name: p.name };
    if (p.is_in_stock === false) return { status: "out_of_stock", name: p.name };
    var id = p.id, label = "", choices = null;
    if (p.type === "variable") {
      var v = pickVariation(p, m.variant);
      if (!v.id) return { status: "needs_options", name: p.name, options: v.options, unavailableCombo: !!v.none };
      id = v.id;
      label = v.label;
      choices = v.choices;
    }
    // Nonce della Store API: lo restituisce la lettura del carrello (funziona anche con le pagine in cache).
    var cr = await storeGet("cart");
    var nonce = cr.headers.get("Nonce") || cr.headers.get("X-WC-Store-API-Nonce") || "";
    var res = await fetch(cfg.storeApi + "cart/add-item", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", Accept: "application/json", Nonce: nonce },
      body: JSON.stringify(choices ? { id: id, quantity: m.quantity, variation: choices } : { id: id, quantity: m.quantity }),
    });
    var j = await res.json().catch(function () { return {}; });
    var title = (p.name || m.name) + (label ? " (" + label + ")" : "");
    // messaggio di WooCommerce come testo semplice
    if (!res.ok) return { status: "error", name: title, message: plainText(j && j.message) };
    // aggiorna mini-carrello e blocchi del tema
    try { if (window.jQuery) window.jQuery(document.body).trigger("wc_fragment_refresh"); } catch (e) {}
    try { document.body.dispatchEvent(new CustomEvent("wc-blocks_added_to_cart", { bubbles: true })); } catch (e) {}
    if (cfg.cartUrl) addLink(t.cartView || "Cart", cfg.cartUrl);
    return { status: "added", name: title, quantity: m.quantity };
  }

  function linksReset() {
    linksEl.innerHTML = "";
    linksEl.hidden = true;
  }

  /** in ascolto: senza microfono, l'invito a scrivere */
  function listenText(c) { return c && c.noMic ? ti.noMic : cfg.i18n.listening; }
  function setState(state, text) {
    root.setAttribute("data-state", state);
    statusEl.textContent = text || "";
    // La pagina può seguire lo stato della chiamata (es. un pulsante "Prova l'assistente").
    try { document.dispatchEvent(new CustomEvent("phonesupport:state", { detail: { state: state } })); } catch (e) {}
  }

  // ------------------------------------------------------------------ call
  var call = null;

  function stopPlayback(c) {
    c.sources.forEach(function (s) { try { s.stop(); } catch (e) {} });
    c.sources = [];
    c.playAt = 0;
  }

  function playChunk(c, b64) {
    var pcm = int16FromB64(b64);
    if (!pcm.length) return;
    var buffer = c.ctx.createBuffer(1, pcm.length, RATE);
    var data = buffer.getChannelData(0);
    for (var i = 0; i < pcm.length; i++) data[i] = pcm[i] / 0x8000;
    var src = c.ctx.createBufferSource();
    src.buffer = buffer;
    src.connect(c.ctx.destination);
    var now = c.ctx.currentTime;
    if (c.playAt < now) c.playAt = now + 0.05;
    src.start(c.playAt);
    c.playAt += buffer.duration;
    c.sources.push(src);
    src.onended = function () {
      c.sources = c.sources.filter(function (s) { return s !== src; });
    };
  }

  function cleanup(text) {
    var c = call;
    call = null;
    if (!c) return;
    c.closed = true;
    navNote.hidden = true;
    // chiamata chiusa dal visitatore o dall'assistente: niente ripresa; cambio di pagina: la ripresa resta
    if (!keepResume) resumeClear();
    keepResume = false;
    fabLabel();
    orderReset(); // l'ordine verificato vale solo durante la chiamata
    try { if (c.ws && c.ws.readyState <= 1) c.ws.close(1000); } catch (e) {}
    if (c.stream) c.stream.getTracks().forEach(function (t) { t.stop(); });
    if (c.ctx) { stopPlayback(c); c.ctx.close(); }
    textReset();
    setState("ended", text || cfg.i18n.ended);
    if (recap) { recap.ws = null; recapOpenBtn.hidden = true; }
    if (contact) { contact.ws = null; contactOpenBtn.hidden = true; }
    // Link citati: il pannello resta aperto, così il visitatore può aprirli; si chiude con "Chiudi".
    // Lo stesso se il visitatore stava compilando l'email del riepilogo o il modulo di contatto.
    if (!linksEl.hidden || (recap && !recapForm.hidden && !recap.email) || (contact && !contactForm.hidden && !contact.saved)) {
      closeBtn.hidden = false;
      return;
    }
    setTimeout(function () {
      if (!call) { panel.hidden = true; fab.hidden = false; setState("idle"); recapReset(); contactReset(); }
    }, (recap && recap.email) || (contact && contact.saved) ? 5000 : 2500);
  }

  async function start() {
    if (call) return;
    var c = (call = { sources: [], playAt: 0, live: false, closed: false, caption: "", captionNew: true });
    textReset();
    recapReset();
    contactReset();
    linksReset();
    orderReset();
    navNote.hidden = !navNote.textContent;
    panel.hidden = false;
    fab.hidden = true;
    setState("connecting", cfg.i18n.connecting);

    try {
      // AudioContext creato nel gesto dell'utente (richiesto da Safari/iOS).
      c.ctx = new (window.AudioContext || window.webkitAudioContext)();
      // il browser sta chiedendo il permesso del microfono: lo diciamo, invece di "Connessione…"
      var askT = setTimeout(function () { if (call === c && !c.stream && ti.micAsk) setState("connecting", ti.micAsk); }, 1200);
      try {
        c.stream = await navigator.mediaDevices.getUserMedia({
          audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 },
        });
      } catch (e) {
        // Senza microfono (assente o negato) la chiamata parte lo stesso se il visitatore può scrivere: scrive le
        // domande nella riga del widget e l'assistente risponde a voce e con il sottotitolo. Al servizio arriva silenzio.
        if (c.closed) return;
        if (!textOn || !ti.noMic) { clearTimeout(askT); return cleanup(cfg.i18n.micDenied); }
        c.noMic = true;
        c.stream = c.ctx.createMediaStreamDestination().stream;
      }
      clearTimeout(askT);
      if (c.closed) return;

      // Cliente collegato: invio cookie + nonce così WordPress sa chi è e passa i suoi ordini.
      // Se il nonce non è più valido (pagina in cache), riprovo come visitatore anonimo.
      var res = null;
      // ripresa dopo un cambio di pagina: il server verifica le battute firmate e le passa all'assistente
      var resumeRec = resumeLoad();
      // lingua della pagina: la chiamata parte in quella lingua (voce e saluto)
      var tb = {};
      if (resumeRec) tb.resume = resumeRec.blob;
      if (/^[a-z]{2}$/.test(pageLang)) tb.lang = pageLang;
      // lingua del browser: se è diversa, l'assistente la riconosce e passa a quella quando il visitatore la parla
      var browserLang = String(navigator.language || "").slice(0, 2).toLowerCase();
      if (/^[a-z]{2}$/.test(browserLang) && browserLang !== pageLang) tb.bl = browserLang;
      // il widget sa mostrare la riga per scrivere: l'assistente può proporla
      if (textOn) tb.text = true;
      if (c.noMic) tb.nomic = true;
      // negozio Shopify con lo snippet: l'assistente può aggiungere al carrello
      if (!cfg.storeApi && shopRoot()) tb.cart = true;
      var tokenBody = tb.resume || tb.lang || tb.bl || tb.text || tb.cart ? JSON.stringify(tb) : undefined;
      var plain = tokenBody ? { "Content-Type": "text/plain" } : {};
      if (cfg.nonce) {
        res = await fetch(cfg.tokenUrl, { method: "POST", credentials: "same-origin", headers: Object.assign({ "X-WP-Nonce": cfg.nonce }, plain), body: tokenBody });
        if (res.status === 403) res = null;
      }
      if (!res) res = await fetch(cfg.tokenUrl, { method: "POST", credentials: "omit", headers: plain, body: tokenBody });
      // 429: tutte le linee del servizio occupate (o troppe chiamate da questo visitatore)
      if (res.status === 429) return cleanup(cfg.i18n.busy || cfg.i18n.error);
      if (!res.ok) throw new Error("token " + res.status);
      var tk = await res.json();
      if (c.closed) return;

      var url = URL.createObjectURL(new Blob([WORKLET], { type: "application/javascript" }));
      await c.ctx.audioWorklet.addModule(url);
      URL.revokeObjectURL(url);
      var mic = c.ctx.createMediaStreamSource(c.stream);
      var node = new AudioWorkletNode(c.ctx, "phonesupport-capture");
      mic.connect(node);
      // Il nodo deve essere collegato a destination per essere processato; uscita muta.
      var mute = c.ctx.createGain();
      mute.gain.value = 0;
      node.connect(mute).connect(c.ctx.destination);

      var ws = (c.ws = new WebSocket(tk.wsUrl + "?token=" + encodeURIComponent(tk.token)));
      node.port.onmessage = function (ev) {
        if (c.live && ws.readyState === 1) {
          ws.send(JSON.stringify({ type: "audio_chunk", audio: b64FromBuffer(ev.data) }));
        }
      };

      ws.onmessage = function (ev) {
        var msg;
        try { msg = JSON.parse(ev.data); } catch (e) { return; }
        switch (msg.type) {
          case "ready_to_start_conversation":
          case "conversation_created":
            c.live = true;
            if (c.noMic) textShow();
            else if (textOn && textForm.hidden) textOpenBtn.hidden = false;
            setState("listening", listenText(c));
            break;
          case "audio_chunk":
            if (msg.audio) playChunk(c, msg.audio);
            if (typeof msg.text === "string") captionAdd(c, msg.text);
            break;
          case "assistant_started_speaking":
            c.captionNew = true;
            setState("speaking", cfg.i18n.speaking);
            break;
          case "assistant_finished_speaking":
            c.captionNew = true;
            setState("listening", listenText(c));
            break;
          case "user_started_speaking":
          case "interrupted_response":
            stopPlayback(c); // l'utente interrompe l'assistente
            c.captionNew = true;
            setState("listening", listenText(c));
            break;
          case "phonesupport_call":
            if (msg.recap && msg.recap.token) {
              recap = {
                callId: msg.callId,
                token: msg.recap.token,
                url: tk.wsUrl.replace(/^ws/, "http").replace(/\/v1\/call$/, "/v1/recap"),
                email: null,
                ws: ws,
              };
              recapOpenBtn.hidden = false;
            }
            if (msg.contact && msg.contact.token) {
              contact = {
                callId: msg.callId,
                token: msg.contact.token,
                url: tk.wsUrl.replace(/^ws/, "http").replace(/\/v1\/call$/, "/v1/contact"),
                saved: false,
                ws: ws,
              };
              contactOpenBtn.hidden = false;
            }
            break;
          case "phonesupport_text_form":
            textShow();
            break;
          case "phonesupport_contact_form":
            contactShow();
            break;
          case "phonesupport_contact_saved":
            contactSaved(msg, msg.source);
            break;
          case "phonesupport_contact_error":
            contactShow();
            contactError(msg.reason);
            break;
          case "phonesupport_link":
            addLink(msg.title, msg.url);
            break;
          case "phonesupport_recap_form":
            recapShow();
            break;
          case "phonesupport_cart_add":
            cartAdd(msg)
              // il motivo va solo nei log del servizio (debug), non all'assistente
              .catch(function (e) { return { status: "error", name: msg.name, debug: String((e && (e.name + ": " + e.message)) || e).slice(0, 200) }; })
              .then(function (r) {
                r.type = "cart_result";
                r.id = msg.id;
                if (ws.readyState === 1) ws.send(JSON.stringify(r));
              });
            break;
          case "phonesupport_resume":
            if (msg.blob) resumeSave(msg.blob);
            break;
          case "phonesupport_lookup":
            if (cfg.lookupUrl && msg.token) lookup = { token: msg.token, ws: ws };
            break;
          case "phonesupport_order_form":
            if (lookup) { orderForm.hidden = false; orderMsg.textContent = ""; }
            break;
          case "phonesupport_recap_email":
            recapSaved(msg.email, msg.source);
            break;
          case "phonesupport_recap_error":
            recapShow();
            recapError(msg.reason);
            break;
          case "error":
            cleanup(cfg.i18n.error);
            break;
          case "phonesupport_ended":
            // lascia finire l'audio già in coda prima di chiudere
            var wait = Math.max(0, (c.playAt - c.ctx.currentTime) * 1000);
            setTimeout(function () { if (call === c) cleanup(); }, wait);
            break;
        }
      };
      ws.onclose = function () {
        if (call !== c) return;
        var wait = Math.max(0, (c.playAt - c.ctx.currentTime) * 1000);
        setTimeout(function () { if (call === c) cleanup(c.live ? undefined : cfg.i18n.error); }, wait);
      };
    } catch (err) {
      if (window.console) console.warn("[PhoneSupport]", err);
      cleanup(cfg.i18n.error);
    }
  }

  // ------------------------------------------------------------------ cambio pagina durante la chiamata
  // La chiamata vive in questa pagina: se il visitatore naviga nella stessa scheda si interrompe. Durante la
  // chiamata i link e le ricerche del sito si aprono in una nuova scheda, così questa pagina resta aperta.
  function sameTabNav(a, ev) {
    if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return false;
    if (root.contains(a)) return false; // i link del widget si aprono già in una nuova scheda
    var target = (a.getAttribute("target") || "").toLowerCase();
    if (target && target !== "_self" && target !== "_top" && target !== "_parent") return false;
    if (a.hasAttribute("download") || a.getAttribute("role") === "button") return false;
    if (/(^|\s)(ajax_add_to_cart|add_to_cart_button)(\s|$)/.test(a.className || "")) return false;
    var url;
    try { url = new URL(a.href, location.href); } catch (e) { return false; }
    if (url.protocol !== "http:" && url.protocol !== "https:") return false; // mailto:, tel:, javascript:
    // stessa pagina con solo un'ancora diversa: nessun cambio di pagina
    if (url.origin === location.origin && url.pathname === location.pathname && url.search === location.search) return false;
    return url.href;
  }
  document.addEventListener("click", function (ev) {
    if (!call || !ev.target || !ev.target.closest) return;
    var a = ev.target.closest("a[href]");
    if (!a) return;
    var href = sameTabNav(a, ev);
    if (!href) return;
    ev.preventDefault();
    window.open(href, "_blank", "noopener");
  });
  document.addEventListener("submit", function (ev) {
    var f = ev.target;
    if (!call || ev.defaultPrevented || !f || root.contains(f)) return;
    // ricerche e filtri (GET) in una nuova scheda; gli altri moduli (es. carrello, accesso) restano come sono
    if ((f.getAttribute("method") || "get").toLowerCase() === "get" && !f.getAttribute("target")) f.setAttribute("target", "_blank");
  });
  // Uscita comunque dalla pagina (Indietro, barra degli indirizzi, ricarica): il browser chiede conferma.
  window.addEventListener("beforeunload", function (ev) {
    if (!call) return;
    ev.preventDefault();
    ev.returnValue = "";
  });

  fab.addEventListener("click", start);
  hangupBtn.addEventListener("click", function () { cleanup(); });
  window.addEventListener("pagehide", function () { keepResume = true; cleanup(); });
  setState("idle");
  // API per la pagina: window.PhoneSupport.open() avvia una chiamata (da un clic dell'utente).
  window.PhoneSupport = { open: function () { start(); }, hangup: function () { cleanup(); } };
  try { document.dispatchEvent(new CustomEvent("phonesupport:ready")); } catch (e) {}
  }
})();
