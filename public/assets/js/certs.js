/* Legends Global — Staff Certification Update front-end controller */
(function () {
  'use strict';

  var MAX_FILE = 8 * 1024 * 1024;
  var MAX_TOTAL = 18 * 1024 * 1024;

  var body = document.body;
  var LG = {
    turnstile: body.getAttribute('data-turnstile') === '1',
    test: body.getAttribute('data-test') === '1',
    steps: JSON.parse(body.getAttribute('data-steps') || '[]'),
    maxOther: +(body.getAttribute('data-maxother') || 6),
    today: body.getAttribute('data-today') || ''
  };

  var form = document.getElementById('certs-form');
  if (!form) return;
  var steps = Array.prototype.slice.call(form.querySelectorAll('.step'));
  var total = steps.length;
  var current = 0, submitted = false, dirty = false;

  var btnBack = document.getElementById('btnBack');
  var btnNext = document.getElementById('btnNext');
  var btnSubmit = document.getElementById('btnSubmit');
  var progressBar = document.getElementById('progressBar');
  var stepName = document.getElementById('stepName');
  var stepCount = document.getElementById('stepCount');

  // ---------------------------------------------------------------- utils
  function $(s, c) { return (c || document).querySelector(s); }
  function $all(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); }
  function digits(s) { return (s || '').replace(/\D+/g, ''); }
  function isVisible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }
  function humanSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : (b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' B'); }

  function fmtPhone(v) {
    var d = digits(v);
    // A leading 1 is the "+1" prefix (ours or a pasted country code), never
    // part of the number itself — NANP area codes cannot start with 1. It
    // must be stripped BEFORE reformatting, or each keystroke re-counts the
    // prefix's 1 as input and the value compounds into garbage.
    if (/^\s*\+?1/.test(v)) d = d.replace(/^1/, '');
    d = d.slice(0, 10);
    if (!d.length) return '';
    if (d.length < 4) return '+1 (' + d;
    if (d.length < 7) return '+1 (' + d.slice(0, 3) + ') ' + d.slice(3);
    return '+1 (' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
  }

  var validators = {
    name: function (v) { return /^[\p{L}][\p{L}\p{M}\s'.\-]*$/u.test(v) ? '' : 'Please use letters only.'; },
    email: function (v) { return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v) ? '' : 'Enter a valid email address.'; },
    tel: function (v) { var d = digits(v); return (d.length >= 10 && d.length <= 15) ? '' : 'Enter a valid phone number.'; },
    date: function (v) { return /^\d{4}-\d{2}-\d{2}$/.test(v) ? '' : 'Enter a valid date.'; }
  };

  // ---------------------------------------------------------------- errors
  function errElFor(input) {
    if (input.hasAttribute('data-of')) { var f = input.closest('.field'); return f ? f.querySelector('[data-err]') : null; }
    var id = input.id || ('f_' + input.name);
    return document.getElementById(id + '-err') || document.getElementById('f_' + input.name + '-err');
  }
  function setError(input, msg) {
    var field = input.closest('.field') || input.parentElement;
    var el = errElFor(input);
    if (msg) { if (field) field.classList.add('invalid'); if (el) { el.textContent = msg; el.classList.add('show'); } }
    else { if (field) field.classList.remove('invalid'); if (el) { el.textContent = ''; el.classList.remove('show'); } }
  }
  function validateInput(input) {
    if (input.disabled || !isVisible(input)) return true;
    var required = input.getAttribute('data-required') === '1';
    if (input.type === 'checkbox') { if (required && !input.checked) { setError(input, 'This is required.'); return false; } setError(input, ''); return true; }
    if (input.type === 'radio') { return true; } // handled per-group
    if (input.type === 'file') {
      if (required && !input.files.length) { setError(input, 'Please upload this file.'); return false; }
      if (input.files[0] && input.files[0].size > MAX_FILE) { setError(input, 'File is too large (max ' + humanSize(MAX_FILE) + ').'); return false; }
      setError(input, ''); return true;
    }
    var val = (input.value || '').trim();
    if (val === '') { if (required) { setError(input, 'This field is required.'); return false; } setError(input, ''); return true; }
    var rule = input.getAttribute('data-validate');
    if (rule && validators[rule]) { var m = validators[rule](val); if (m) { setError(input, m); return false; } }
    setError(input, ''); return true;
  }
  function radioGroupOk(name) {
    var els = $all('input[name="' + name + '"]', form);
    if (!els.length || els[0].getAttribute('data-required') !== '1') return true;
    var checked = els.some(function (r) { return r.checked; });
    var errId = 'f_' + name + '-err', el = document.getElementById(errId);
    if (!checked) { if (el) { el.textContent = 'Please choose an option.'; el.classList.add('show'); } return false; }
    if (el) { el.textContent = ''; el.classList.remove('show'); } return true;
  }

  // ---------------------------------------------------------------- phone format
  function attachPhone(inp) {
    inp.addEventListener('input', function () {
      // Only reformat while the caret is at the end — reformatting during a
      // mid-string edit would yank the cursor to the end on every keystroke.
      if (inp.selectionStart === inp.value.length) inp.value = fmtPhone(inp.value);
    });
    inp.addEventListener('blur', function () { inp.value = fmtPhone(inp.value); });
  }
  $all('[data-phone]', form).forEach(attachPhone);

  // ---------------------------------------------------------------- named certifications
  function refreshCerts() {
    $all('.cert:not(.ocert)').forEach(function (c) {
      var has = c.querySelector('input[data-cert-has]:checked');
      var yes = has && has.value === 'yes';
      var bodyEl = c.querySelector('.cert-body');
      if (bodyEl) bodyEl.hidden = !yes;
      $all('.cert-body input, .cert-body select', c).forEach(function (i) {
        var core = /_(cert_id|issued|expiry|provider|document)$/.test(i.name);
        if (core) i.setAttribute('data-required', yes ? '1' : '');
        if (!yes) setError(i, '');
      });
    });
  }
  $all('input[data-cert-has]').forEach(function (r) { r.addEventListener('change', refreshCerts); });

  // ---------------------------------------------------------------- other certifications
  var ocertsWrap = document.getElementById('ocerts');
  var ocertTpl = document.getElementById('ocert-template');
  function reindexOcerts() {
    $all('.ocert', ocertsWrap).forEach(function (c, i) {
      $all('[data-of]', c).forEach(function (inp) {
        inp.name = 'other_' + (i + 1) + '_' + inp.getAttribute('data-of');
      });
    });
  }
  function ocertHasData(c) {
    var any = false;
    $all('[data-of]', c).forEach(function (inp) {
      if (inp.type === 'file') { if (inp.files && inp.files.length) any = true; }
      else if ((inp.value || '').trim() !== '') any = true;
    });
    return any;
  }
  // A row with ANY data needs at least the certification name, the issued
  // date, and the certificate upload. A fully blank row is simply ignored.
  function refreshOcerts() {
    $all('.ocert', ocertsWrap).forEach(function (c) {
      var need = ocertHasData(c);
      ['name', 'issued', 'document'].forEach(function (k) {
        var inp = c.querySelector('[data-of="' + k + '"]');
        if (!inp) return;
        inp.setAttribute('data-required', need ? '1' : '');
        if (!need) setError(inp, '');
      });
    });
  }
  function addOcert() {
    if ($all('.ocert', ocertsWrap).length >= LG.maxOther) {
      var oe = document.getElementById('ocerts-err');
      if (oe) { oe.textContent = 'You can add up to ' + LG.maxOther + ' certifications.'; oe.classList.add('show'); }
      return null;
    }
    var node = ocertTpl.content.cloneNode(true);
    ocertsWrap.appendChild(node);
    var c = ocertsWrap.lastElementChild;
    reindexOcerts();
    var rm = c.querySelector('.remove-ocert');
    if (rm) rm.addEventListener('click', function () { c.remove(); reindexOcerts(); refreshOcerts(); });
    return c;
  }
  if (document.getElementById('addOcert')) {
    document.getElementById('addOcert').addEventListener('click', function () {
      var c = addOcert();
      if (c) { var f = c.querySelector('[data-of="name"]'); if (f) f.focus(); }
    });
  }
  ocertsWrap.addEventListener('input', refreshOcerts);
  ocertsWrap.addEventListener('change', refreshOcerts);

  // ---------------------------------------------------------------- work/study permit
  var permitBlock = document.getElementById('permit-block');
  var irccBlock = document.getElementById('ircc-block');
  var permitFields = ['permit_type', 'permit_number', 'permit_issued', 'permit_expiry'];
  function refreshPermit() {
    var checked = form.querySelector('input[name="permit_has"]:checked');
    var yes = checked && checked.value === 'yes';
    permitBlock.hidden = !yes;
    permitFields.forEach(function (n) { var el = form.elements[n]; if (el) { if (yes) el.setAttribute('data-required', '1'); else { el.removeAttribute('data-required'); setError(el, ''); } } });
    var pd = form.elements['permit_document']; if (pd) pd.setAttribute('data-required', yes ? '1' : '');
    if (!yes) { irccBlock.hidden = true; } else { refreshPermitExpiry(); }
  }
  function refreshPermitExpiry() {
    if (permitBlock.hidden) { irccBlock.hidden = true; return; }
    var exp = (form.elements['permit_expiry'] || {}).value || '';
    var expired = /^\d{4}-\d{2}-\d{2}$/.test(exp) && exp < LG.today;
    irccBlock.hidden = !expired;
    ['ircc_letter_id', 'ircc_document'].forEach(function (n) { var el = form.elements[n]; if (el) { if (expired) el.setAttribute('data-required', '1'); else { el.removeAttribute('data-required'); setError(el, ''); } } });
  }
  $all('input[name="permit_has"]', form).forEach(function (r) { r.addEventListener('change', refreshPermit); });
  var pe = form.querySelector('[data-permit-expiry]'); if (pe) pe.addEventListener('change', refreshPermitExpiry);

  // ---------------------------------------------------------------- files
  function totalUpload() { var t = 0; $all('input[type=file]', form).forEach(function (i) { if (i.files[0]) t += i.files[0].size; }); return t; }
  // Delegated so dynamically-added "other certification" uploads are covered.
  form.addEventListener('change', function (e) {
    var inp = e.target;
    if (!inp || inp.type !== 'file') return;
    var wrap = inp.closest('.filefield'), label = wrap ? wrap.querySelector('[data-filename]') : null, f = inp.files[0];
    if (label) { label.textContent = f ? (f.name + ' · ' + humanSize(f.size)) : ''; label.classList.toggle('toobig', f && f.size > MAX_FILE); }
    validateInput(inp);
  });
  function setFile(inp, file) { if (!inp) return; var dt = new DataTransfer(); dt.items.add(file); inp.files = dt.files; inp.dispatchEvent(new Event('change', { bubbles: true })); }

  // ---------------------------------------------------------------- signature
  var pad = document.getElementById('signaturePad'), sigInput = document.getElementById('signatureInput'), hasSig = false;
  if (pad) {
    var ctx = pad.getContext('2d');
    function resetPad() { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, pad.width, pad.height); ctx.strokeStyle = '#12142a'; ctx.lineWidth = 2.4; ctx.lineJoin = 'round'; ctx.lineCap = 'round'; hasSig = false; }
    resetPad();
    var drawing = false, lx = 0, ly = 0;
    function pos(e) { var r = pad.getBoundingClientRect(), sx = pad.width / r.width, sy = pad.height / r.height; var cx = (e.touches ? e.touches[0].clientX : e.clientX) - r.left, cy = (e.touches ? e.touches[0].clientY : e.clientY) - r.top; return { x: cx * sx, y: cy * sy }; }
    function start(e) { drawing = true; var p = pos(e); lx = p.x; ly = p.y; e.preventDefault(); }
    function move(e) { if (!drawing) return; var p = pos(e); ctx.beginPath(); ctx.moveTo(lx, ly); ctx.lineTo(p.x, p.y); ctx.stroke(); lx = p.x; ly = p.y; hasSig = true; e.preventDefault(); }
    function end() { drawing = false; }
    pad.addEventListener('mousedown', start); pad.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
    pad.addEventListener('touchstart', start, { passive: false }); pad.addEventListener('touchmove', move, { passive: false }); pad.addEventListener('touchend', end);
    document.getElementById('sigClear').addEventListener('click', function () { resetPad(); sigInput.value = ''; });
  }
  function signatureData() { return (pad && hasSig) ? pad.toDataURL('image/png') : ''; }

  // ---------------------------------------------------------------- validation per step
  function customStepCheck(index, stepEl, silent) {
    var bad = null, failed = false;
    function fail(el) { failed = true; if (el && !bad) bad = el; }
    // radio groups on this step
    var radioNames = {};
    $all('input[type=radio][data-required]', stepEl).forEach(function (r) { radioNames[r.name] = 1; });
    Object.keys(radioNames).forEach(function (n) { if (!radioGroupOk(n)) fail($('input[name="' + n + '"]', stepEl)); });

    if (index === 2) { refreshCerts(); refreshOcerts(); }
    if (index === 3) { refreshPermit(); }
    if (index === total - 1) {
      if (!signatureData()) { var se = document.getElementById('f_signature-err'); if (se) { se.textContent = 'Please sign above.'; se.classList.add('show'); } fail(pad); }
      if (LG.turnstile && !LG.test) { var t = form.querySelector('[name="cf-turnstile-response"]'), te = document.getElementById('turnstile-err'); if (!t || !t.value) { if (te) { te.textContent = 'Please complete the verification.'; te.classList.add('show'); } fail($('.turnstile-wrap')); } else if (te) te.classList.remove('show'); }
    }
    return failed ? (bad || true) : null;
  }
  function validateStep(index, silent) {
    var el = steps[index], was = el.hidden; if (was) el.hidden = false;
    var custom = customStepCheck(index, el, silent); // refreshes requiredness first
    var ok = true, firstBad = null;
    $all('input,select,textarea', el).forEach(function (inp) { if (!validateInput(inp)) { ok = false; if (!firstBad) firstBad = inp; } });
    if (custom) { ok = false; if (custom !== true && !firstBad) firstBad = custom; }
    if (was) el.hidden = true;
    if (!ok && !silent && firstBad && firstBad.focus) { try { firstBad.focus({ preventScroll: false }); } catch (e) { firstBad.focus(); } firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    return ok;
  }

  // ---------------------------------------------------------------- navigation
  function showStep(i) {
    current = Math.max(0, Math.min(total - 1, i));
    steps.forEach(function (s, n) { s.hidden = n !== current; });
    progressBar.style.width = ((current + 1) / total * 100) + '%';
    stepName.textContent = LG.steps[current] || ('Step ' + (current + 1));
    stepCount.textContent = 'Step ' + (current + 1) + ' of ' + total;
    btnBack.hidden = current === 0;
    var last = current === total - 1;
    btnNext.hidden = last; btnSubmit.hidden = !last;
    if (current === 2) { refreshCerts(); refreshOcerts(); }
    if (last) buildReview();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  btnNext.addEventListener('click', function () { if (validateStep(current)) showStep(current + 1); });
  btnBack.addEventListener('click', function () { showStep(current - 1); });
  form.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit' && current < total - 1) { e.preventDefault(); btnNext.click(); } });
  form.addEventListener('input', function (e) { dirty = true; var f = e.target.closest('.field'); if (f && f.classList.contains('invalid')) validateInput(e.target); });

  // ---------------------------------------------------------------- review
  function val(n) { var el = form.elements[n]; if (!el) return ''; if (el.length && el[0] && el[0].type === 'radio') { var c = form.querySelector('input[name="' + n + '"]:checked'); return c ? c.value : ''; } return (el.value || '').trim(); }
  function fileName(n) { var el = form.elements[n]; return (el && el.files && el.files[0]) ? el.files[0].name : ''; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function buildReview() {
    var certLines = [];
    $all('.cert:not(.ocert)').forEach(function (c) {
      var key = c.getAttribute('data-cert');
      var label = c.querySelector('legend').textContent.trim();
      var has = val(key + '_has');
      certLines.push([label, has === 'yes'
        ? ('Yes — ' + [val(key + '_cert_id'), val(key + '_issued') && ('issued ' + val(key + '_issued')), val(key + '_expiry') && ('expires ' + val(key + '_expiry')), fileName(key + '_document')].filter(Boolean).join(' · '))
        : (has === 'no' ? 'No' : '')]);
    });
    var others = $all('.ocert', ocertsWrap).map(function (c) {
      var n = (c.querySelector('[data-of="name"]').value || '').trim();
      var inp = c.querySelector('[data-of="document"]');
      var f = (inp && inp.files && inp.files[0]) ? inp.files[0].name : '';
      return n ? (n + (f ? ' (' + f + ')' : '')) : '';
    }).filter(Boolean).join(' · ');
    var permit = val('permit_has') === 'yes'
      ? ['Yes', val('permit_type'), val('permit_number'), val('permit_expiry') && ('expires ' + val('permit_expiry')), fileName('permit_document')].filter(Boolean).join(' · ')
      : (val('permit_has') === 'no' ? 'No' : '');
    var secs = [
      ['Your Details', [['Name', [val('first_name'), val('middle_name'), val('last_name')].filter(Boolean).join(' ')], ['Email', val('primary_email')], ['Mobile', val('mobile_phone')], ['Position', val('position')]]],
      ['Certifications', certLines],
      ['Other Certifications', [['Added', others]]],
      ['Work / Study Permit', [['Permit', permit]]]
    ];
    var html = '';
    secs.forEach(function (s) { html += '<div class="review-sec"><h4>' + s[0] + '</h4><dl>'; s[1].forEach(function (r) { html += '<div><dt>' + esc(r[0]) + '</dt><dd>' + (r[1] ? esc(r[1]) : '<span class="miss">— not provided —</span>') + '</dd></div>'; }); html += '</dl></div>'; });
    document.getElementById('reviewSummary').innerHTML = html;
  }

  // ---------------------------------------------------------------- server errors
  function applyServerErrors(errors) {
    var firstStep = total, firstEl = null;
    Object.keys(errors).forEach(function (key) {
      var el = null, m = key.match(/^other_(\d+)_(.+)$/);
      if (m) {
        var c = $all('.ocert', ocertsWrap)[+m[1] - 1];
        el = c ? c.querySelector('[data-of="' + m[2] + '"]') : null;
        if (c) { var ee = c.querySelector('[data-err="' + m[2] + '"]'); if (ee) { ee.textContent = errors[key]; ee.classList.add('show'); } }
      } else {
        el = form.elements[key]; if (el && el.length && !el.name) el = el[0]; if (el) setError(el, errors[key]);
      }
      if (el) { var sec = el.closest('.step'); if (sec) { var idx = +sec.getAttribute('data-step'); if (idx < firstStep) { firstStep = idx; firstEl = el; } } }
    });
    if (firstStep < total) { showStep(firstStep); if (firstEl) setTimeout(function () { firstEl.scrollIntoView({ behavior: 'smooth', block: 'center' }); firstEl.focus && firstEl.focus(); }, 120); }
  }
  function banner(msg) {
    var b = document.getElementById('formErrorBanner');
    if (!b) { b = document.createElement('div'); b.id = 'formErrorBanner'; b.setAttribute('role', 'alert'); b.className = 'errbanner'; document.body.appendChild(b); }
    b.textContent = msg; b.style.display = 'block'; clearTimeout(b._t); b._t = setTimeout(function () { b.style.display = 'none'; }, 7000);
  }

  // ---------------------------------------------------------------- submit
  var sending = document.getElementById('sendingOverlay'), success = document.getElementById('successOverlay');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var allOk = true, jumpTo = null;
    for (var i = 0; i < total; i++) { if (!validateStep(i, true)) { allOk = false; if (jumpTo === null) jumpTo = i; } }
    if (!allOk) { if (jumpTo !== null && jumpTo !== current) showStep(jumpTo); validateStep(jumpTo); banner('Please fix the highlighted fields before submitting.'); return; }
    if (totalUpload() > MAX_TOTAL) { banner('Your uploads exceed ' + humanSize(MAX_TOTAL) + '. Please use smaller files.'); return; }
    var sd = signatureData(); if (!sd) { showStep(total - 1); banner('Please add your signature.'); return; }
    sending.hidden = false; btnSubmit.disabled = true;
    function doSend(fd) {
      fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, formError: 'Unexpected server response (HTTP ' + r.status + '). Please try again; if it keeps happening, contact Human Resources and mention this code.' }; }); })
        .then(function (data) {
          sending.hidden = true; btnSubmit.disabled = false;
          if (data.ok) {
            submitted = true; document.getElementById('successRef').textContent = data.reference || '—';
            var sn = document.getElementById('successNote');
            if (sn) { sn.textContent = data.note || ''; sn.hidden = !data.note; }
            success.hidden = false;
          }
          else { if (window.turnstile) try { turnstile.reset(); } catch (e) {} if (data.errors) { applyServerErrors(data.errors); banner('Some details need attention.'); } else banner(data.formError || 'We could not process your submission.'); }
        })
        .catch(function () { sending.hidden = true; btnSubmit.disabled = false; banner('Network error. Please try again.'); });
    }
    // Send the signature as a real file part: host firewalls often 403 a
    // large base64 blob in a text field but accept it as an ordinary upload.
    // The data-URL text field remains the fallback if toBlob is unavailable.
    sigInput.value = '';
    if (pad && pad.toBlob) {
      pad.toBlob(function (b) {
        if (!b) sigInput.value = sd;
        var fd = new FormData(form);
        if (b) fd.append('signature_file', b, 'signature.png');
        doSend(fd);
      }, 'image/png');
    } else {
      sigInput.value = sd;
      doSend(new FormData(form));
    }
  });
  window.addEventListener('beforeunload', function (e) { if (dirty && !submitted) { e.preventDefault(); e.returnValue = ''; } });

  // ---------------------------------------------------------------- TEST autofill
  if (LG.test && document.getElementById('fillTest')) {
    document.getElementById('fillTest').addEventListener('click', fillTest);
  }
  function tinyPdf() { return new File([new Blob(['%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF'], { type: 'application/pdf' })], 'test.pdf', { type: 'application/pdf' }); }
  function setVal(name, v) { var el = form.elements[name]; if (!el) return; el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
  function setSel(el, v) { if (!el) return; el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }
  function pickRadio(name, v) { var r = form.querySelector('input[name="' + name + '"][value="' + v + '"]'); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); } }
  function futureDate(years) { var d = new Date(); d.setFullYear(d.getFullYear() + years); return d.toISOString().slice(0, 10); }
  function pastDate(days) { var d = new Date(); d.setDate(d.getDate() - days); return d.toISOString().slice(0, 10); }
  // Fills the HARDEST path: both named certs held (details + uploads), two
  // "other" certifications, and an EXPIRED work permit (IRCC letter chain).
  function fillTest() {
    form.elements['privacy_ack'].checked = true;
    setVal('first_name', 'Jane'); setVal('middle_name', 'A'); setVal('last_name', 'Sample');
    setVal('primary_email', 'jane.sample@example.com');
    setVal('mobile_phone', '4165550142');
    setVal('position', 'Server');
    // Named certifications
    ['smartserve', 'foodsafety'].forEach(function (key) {
      pickRadio(key + '_has', 'yes');
      setVal(key + '_cert_id', key.toUpperCase() + '-99887');
      setVal(key + '_issued', '2024-06-01'); setVal(key + '_expiry', futureDate(3));
      if (form.elements[key + '_provider']) setVal(key + '_provider', 'Toronto Training Institute');
      setFile(form.elements[key + '_document'], tinyPdf());
    });
    // Other certifications: two rows
    while ($all('.ocert', ocertsWrap).length < 2) { if (!addOcert()) break; }
    $all('.ocert', ocertsWrap).forEach(function (c, i) {
      var names = ['Standard First Aid & CPR-C', 'WHMIS 2015'];
      c.querySelector('[data-of="name"]').value = names[i] || ('Training ' + (i + 1));
      c.querySelector('[data-of="provider"]').value = i === 0 ? 'Canadian Red Cross' : 'Online Safety College';
      c.querySelector('[data-of="cert_id"]').value = 'OC-' + (1000 + i);
      c.querySelector('[data-of="issued"]').value = '2024-03-15';
      if (i === 0) c.querySelector('[data-of="expiry"]').value = futureDate(2);
      setFile(c.querySelector('[data-of="document"]'), tinyPdf());
    });
    refreshOcerts();
    // Expired work permit → IRCC letter chain
    pickRadio('permit_has', 'yes');
    setSel(form.elements['permit_type'], 'work'); setVal('permit_number', 'P123456789');
    setVal('permit_issued', '2024-01-15'); setVal('permit_expiry', pastDate(10));
    setVal('ircc_letter_id', 'IRCC-2026-778899');
    setFile(form.elements['permit_document'], tinyPdf());
    setFile(form.elements['ircc_document'], tinyPdf());
    // Declaration + signature
    form.elements['declaration_ack'].checked = true;
    setVal('employee_name', 'Jane A Sample');
    if (pad) { var x = pad.getContext('2d'); x.beginPath(); x.moveTo(20, 120); x.lineTo(120, 40); x.lineTo(220, 120); x.lineTo(400, 60); x.stroke(); hasSig = true; }
    banner('Test data filled (all conditional paths) — jump to Review & Sign and submit.');
  }

  showStep(0);
})();
