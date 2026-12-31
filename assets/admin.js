/* বীজ ফানেল — অ্যাডমিন UI (v6.2) */
(function ($) {
  'use strict';
  var root = $('#bja');
  if (!root.length) { return; }
  var form = $('#bj-form');
  var D = window.BIJF || {ajax: '', nonce: '', themes: [], spacing: [], products: []};
  var ready = false, dirty = false;

  /* ---------- সাধারণ হেল্পার ---------- */
  var BN = {'০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4', '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9'};
  function en(s) { return String(s == null ? '' : s).replace(/[০-৯]/g, function (c) { return BN[c]; }); }
  function clean(s) { return String(s == null ? '' : s).replace(/[|\r\n]+/g, ' ').replace(/\s+/g, ' ').trim(); }
  function markDirty() {
    if (!ready) { return; }
    dirty = true;
    $('#bj-dirty').addClass('on').text('পরিবর্তন সেভ করা হয়নি');
  }
  function val(id) { return $('#bj_' + id).val() || ''; }

  /* ---------- ট্যাব ---------- */
  var tabs = root.find('.bj-tabs button'), panes = root.find('.bj-pane');
  function showTab(key) {
    if (!panes.filter('[data-pane="' + key + '"]').length) { key = 'dash'; }
    tabs.each(function () { $(this).toggleClass('on', $(this).data('tab') === key).attr('aria-selected', $(this).data('tab') === key); });
    panes.each(function () { $(this).toggleClass('on', $(this).data('pane') === key); });
    try { sessionStorage.setItem('bjtab', key); } catch (e) {}
  }
  tabs.on('click', function () { showTab($(this).data('tab')); window.scrollTo({top: 0}); });
  var start = 'dash';
  try { start = sessionStorage.getItem('bjtab') || 'dash'; } catch (e) {}
  if (/^#tab-/.test(location.hash)) { start = location.hash.slice(5); }
  showTab(start);

  /* ---------- রঙ পিকার, প্রিভিউ ---------- */
  function preview() {
    var p = document.getElementById('bj-prev');
    if (!p) { return; }
    p.style.setProperty('--pv-cm', val('cm')); p.style.setProperty('--pv-ca', val('ca'));
    p.style.setProperty('--pv-cc', val('cc')); p.style.setProperty('--pv-cb', val('cb'));
    p.style.setProperty('--pv-ct', val('ct')); p.style.setProperty('--pv-r', (parseInt(val('r'), 10) || 0) + 'px');
  }
  $('.bc').each(function () {
    $(this).wpColorPicker({
      change: function () { var el = this; setTimeout(function () { preview(); markDirty(); }, 0); },
      clear: function () { setTimeout(function () { preview(); markDirty(); }, 0); }
    });
  });
  function setColor(id, v) {
    var el = $('#bj_' + id);
    if (el.length && el.wpColorPicker) { try { el.wpColorPicker('color', v); } catch (e) { el.val(v); } } else { el.val(v); }
    el.val(v);
  }
  $('.bj-theme').on('click', function () {
    var t = D.themes[$(this).data('i')];
    if (!t) { return; }
    ['cm', 'ca', 'cc', 'cb', 'ct'].forEach(function (k) { setColor(k, t[k]); });
    $('.bj-theme').removeClass('on'); $(this).addClass('on');
    preview(); markDirty();
  });
  $('.bj-sp').on('click', function () {
    var s = D.spacing[$(this).data('i')];
    if (!s) { return; }
    ['pad', 'hpad', 'gap'].forEach(function (k) { $('#bj_' + k).val(s[k]).trigger('input'); });
    markDirty();
  });

  /* ---------- স্লাইডার ↔ সংখ্যা ---------- */
  root.on('input', 'input[type=range][data-for]', function () {
    $('#' + $(this).data('for')).val(this.value).trigger('change');
    if ($(this).data('for') === 'bj_r') { preview(); }
  });
  root.on('input change', '.bj-rg input[type=number]', function () {
    $(this).closest('.bj-rg').find('input[type=range]').val(this.value);
    if (this.id === 'bj_r') { preview(); }
  });

  /* ---------- পাসওয়ার্ড দেখান/লুকান ---------- */
  root.on('click', '.bj-eye', function () {
    var i = $(this).siblings('input');
    i.attr('type', i.attr('type') === 'password' ? 'text' : 'password');
  });

  /* ---------- ছবি বাছাই ---------- */
  root.on('click', '.bpick', function (e) {
    e.preventDefault();
    var w = $(this).closest('.bj-img');
    var f = wp.media({multiple: false, library: {type: 'image'}});
    f.on('select', function () {
      var u = f.state().get('selection').first().toJSON().url;
      w.find('.bi').val(u).trigger('input');
      w.find('img').attr('src', u).css('visibility', 'visible');
    });
    f.open();
  });
  root.on('click', '.bj-imgrm', function (e) {
    e.preventDefault();
    var w = $(this).closest('.bj-img');
    w.find('.bi').val('').trigger('input');
    w.find('img').css('visibility', 'hidden');
  });

  /* ---------- ভ্যালিডেশন ---------- */
  var RULES = {
    phone: function (v) { return !v || /X/i.test(v) || /^01\d{9}$/.test(v) ? '' : 'নম্বরটি ০১ দিয়ে শুরু করে ১১ ডিজিটের হতে হবে (যেমন 01712345678)'; },
    wa_phone: function (v) { return !v || /^01\d{9}$/.test(v) ? '' : 'নম্বরটি ০১ দিয়ে শুরু করে ১১ ডিজিটের হতে হবে'; },
    wa: function (v) { return !v || /X/i.test(v) || /^8801\d{9}$/.test(v) ? '' : 'দেশের কোডসহ ১৩ ডিজিট দিন (যেমন 8801712345678)'; },
    fb_px: function (v) { return !v || /^\d{10,20}$/.test(v) ? '' : 'Pixel ID শুধু সংখ্যা, সাধারণত ১৫-১৬ ডিজিটের'; },
    tt_px: function (v) { return !v || /^[A-Za-z0-9]{8,30}$/.test(v) ? '' : 'TikTok Pixel ID শুধু ইংরেজি অক্ষর ও সংখ্যা'; },
    fb_tok: function (v) { return !v || v.length >= 60 ? '' : 'টোকেন সাধারণত অনেক লম্বা — পুরোটা কপি হয়েছে তো?'; },
    fb_test: function (v) { return !v || /^[A-Za-z0-9]+$/.test(v) ? '' : 'Test code-এ শুধু অক্ষর ও সংখ্যা থাকে (যেমন TEST12345)'; },
    ga4: function (v) { return !v || /^G-[A-Za-z0-9]{6,}$/.test(v) ? '' : 'Measurement ID দেখতে G-XXXXXXXXXX এর মতো হবে'; },
    gtm_id: function (v) { return !v || /^GTM-[A-Za-z0-9]{4,12}$/i.test(v) ? '' : 'GTM ID দেখতে GTM-XXXXXXX এর মতো হবে'; },
    hook_url: function (v) { return !v || /^https?:\/\/\S+$/.test(v) ? '' : 'পুরো URL দিন (https:// দিয়ে শুরু)'; }
  };
  var NUMERIC = {phone: 1, wa: 1, wa_phone: 1, fb_px: 1};
  function check(input) {
    var k = input.data('v'), r = RULES[k];
    if (!r) { return true; }
    var v = input.val();
    if (NUMERIC[k]) { v = en(v); }
    if (k === 'fb_px') { v = v.replace(/\D/g, ''); }
    if (k === 'phone' || k === 'wa_phone' || k === 'wa') { v = v.replace(/[\s-]/g, ''); }
    var msg = r(v), box = input.closest('.bj-f');
    box.toggleClass('bad', !!msg);
    box.find('.bj-err').text(msg).prop('hidden', !msg);
    return !msg;
  }
  root.on('focusout', 'input[data-v]', function () {
    var i = $(this), k = i.data('v');
    if (NUMERIC[k]) {
      var v = en(i.val());
      if (k === 'fb_px') { v = v.replace(/\D/g, ''); }
      else { v = v.replace(/[\s-]/g, ''); }
      i.val(v);
    }
    check(i);
    badges();
  });
  root.on('input', 'input[data-v]', function () { var i = $(this); if (i.closest('.bj-f').hasClass('bad')) { check(i); } badges(); });

  /* ---------- ট্র্যাকিং ব্যাজ (লাইভ) ---------- */
  function setBadge(id, cls, txt) { $(id).attr('class', 'bj-badge ' + cls).text(txt); }
  function badges() {
    var px = val('fb_px'), tok = val('fb_tok');
    if (px && tok) { setBadge('#bj-b-fb', 'ok', '✅ সংযুক্ত'); }
    else if (px) { setBadge('#bj-b-fb', 'warn', '⚠️ শুধু Pixel (সার্ভার ইভেন্ট বন্ধ)'); }
    else { setBadge('#bj-b-fb', 'off', 'সেট করা নেই'); }
    setBadge('#bj-b-tt', val('tt_px') ? 'ok' : 'off', val('tt_px') ? '✅ চালু' : 'সেট করা নেই');
    var g = val('ga4'), gs = val('ga_sec');
    if (g && gs) { setBadge('#bj-b-ga', 'ok', '✅ সংযুক্ত'); }
    else if (g) { setBadge('#bj-b-ga', 'warn', '⚠️ শুধু ব্রাউজার ট্র্যাকিং'); }
    else { setBadge('#bj-b-ga', 'off', 'সেট করা নেই'); }
  }

  /* ---------- কানেকশন টেস্ট ---------- */
  root.on('click', '[data-test]', function () {
    var b = $(this), what = b.data('test'), msg = b.closest('.bj-test').find('.bj-testmsg');
    var data = {action: 'bijf_ui_test', nonce: D.nonce, what: what, px: val('fb_px'), tok: val('fb_tok'), test: val('fb_test'), ga: val('ga4'), gsec: val('ga_sec')};
    b.prop('disabled', true);
    msg.attr('class', 'bj-testmsg wait').text('টেস্ট চলছে…');
    $.post(D.ajax, data).done(function (r) {
      var m = r && r.data && r.data.msg ? r.data.msg : 'অজানা উত্তর';
      msg.attr('class', 'bj-testmsg ' + (r && r.success ? (/^⚠/.test(m) ? 'wait' : 'ok') : 'no')).text(m);
    }).fail(function () {
      msg.attr('class', 'bj-testmsg no').text('❌ সার্ভারের সাথে যোগাযোগ হয়নি — আবার চেষ্টা করুন।');
    }).always(function () { b.prop('disabled', false); });
  });

  /* ---------- রিপিটার ---------- */
  var SPAN = {
    products: [2, 1, 2, 1], combo_list: [3, 1, 2], ben: [2, 4], faq: [2, 4], strip: [1, 5], thxs: [6],
    packs: [2, 1, 1, 1, 1], xprods: [2, 1, 1, 2]
  };
  function prodSelect(cur) {
    var s = $('<select class="bj-in"></select>'), found = false, all = D.products || [];
    function fill(q) {
      var keep = String(s.val() || cur || ''), n = 0;
      q = en(q).toLowerCase().trim();
      s.empty().append($('<option value="">— প্রোডাক্ট বাছুন —</option>'));
      all.forEach(function (p) {
        var sel = String(p[0]) === keep;
        if (sel) { found = true; }
        if (!sel && q && (String(p[1]).toLowerCase().indexOf(q) < 0 && String(p[0]) !== q)) { return; }
        if (!sel && ++n > 150) { return; }
        s.append($('<option></option>').attr('value', p[0]).text(p[1]).prop('selected', sel));
      });
      if (keep && !found) { s.append($('<option selected></option>').attr('value', keep).text('প্রোডাক্ট #' + keep + ' (তালিকায় নেই)')); }
    }
    fill('');
    if (all.length < 6) { return s; }
    /* অনেক প্রোডাক্ট থাকলে নাম বা ID লিখে খুঁজে বাছাই — সার্চ বক্স সেভ হয় না, শুধু তালিকা ছাঁটে */
    var q = $('<input type="search" class="bj-ps" placeholder="🔍 নাম বা ID লিখে খুঁজুন">').css({display: 'block', width: '100%', marginBottom: '6px'});
    q.on('input change', function (e) { e.stopPropagation(); fill(this.value); });
    return $('<div class="bj-psw"></div>').append(q, s);
  }
  function shipCell(cur) {
    var wrap = $('<div class="bj-ship"></div>'), mode = $('<select class="bj-in bj-sm"><option value="d">ডিফল্ট</option><option value="f">ফ্রি</option><option value="c">নির্দিষ্ট ৳</option></select>'), num = $('<input type="number" min="0" class="bj-in bj-sn" style="display:none">');
    var c = en(cur).toLowerCase().trim();
    if (c === '') { mode.val('d'); }
    else if (/free|ফ্রি/.test(c)) { mode.val('f'); }
    else { var n = parseFloat(c.replace(/[^0-9.]/g, '')); if (!n) { mode.val('f'); } else { mode.val('c'); num.val(n).show(); } }
    mode.on('change', function () { num.toggle(mode.val() === 'c'); });
    return wrap.append(mode, num);
  }
  function imgCell(cur) {
    var w = $('<div class="bj-img"><img alt=""><div><input type="hidden" class="bi bj-in"><button type="button" class="button bpick">📷 ছবি</button> <button type="button" class="button-link bj-imgrm">মুছুন</button></div></div>');
    w.find('.bi').val(cur || '');
    var im = w.find('img');
    if (cur) { im.attr('src', cur); } else { im.css('visibility', 'hidden'); }
    im.on('error', function () { $(this).css('visibility', 'hidden'); });
    return w;
  }
  function buildCell(c, v, span) {
    var type = c[2], cell = $('<div class="bj-cell"></div>').css('grid-column', 'span ' + span), lab = $('<label></label>').text(c[1]), inp;
    if (type === 'textarea') { inp = $('<textarea rows="2" class="bj-in"></textarea>').val(v); }
    else if (type === 'number') { inp = $('<input type="number" min="0" class="bj-in">').val(v); }
    else if (type === 'product') { inp = prodSelect(v); }
    else if (type === 'ship') { inp = shipCell(v); }
    else if (type === 'image') { inp = imgCell(v); }
    else { inp = $('<input type="text" class="bj-in">').val(v); }
    if (c[3] && type !== 'product' && type !== 'image' && type !== 'ship') { inp.attr('placeholder', c[3]); }
    if (type === 'emoji') { inp.css('max-width', '90px'); }
    return cell.append(lab, inp);
  }
  function cellValue(c, cell) {
    var type = c[2];
    if (type === 'ship') {
      var m = cell.find('select').val();
      return m === 'f' ? '0' : (m === 'c' ? String(parseFloat(cell.find('.bj-sn').val()) || '') : '');
    }
    if (type === 'image') { return cell.find('.bi').val() || ''; }
    return cell.find('.bj-in').first().val() || '';
  }

  function Rep(el) {
    var self = this;
    this.el = $(el); this.type = this.el.data('type');
    this.cols = this.el.data('cols'); this.item = this.el.data('item');
    this.box = this.el.find('.bj-rows'); this.ser = this.el.find('.bj-ser');
    this.span = SPAN[this.type] || [];
    this.fill(this.el.data('rows') || []);
    this.el.find('.bj-add').on('click', function () {
      var blank = self.cols.map(function (c) { return c[0] === 'icon' ? '🌱' : ''; });
      self.add(blank).find('.bj-in').first().focus();
      self.sync();
    });
    this.box.on('input change', '.bj-in', function () { self.sync(); });
    this.box.on('click', '.bj-del', function () { $(this).closest('.bj-row').remove(); self.sync(); });
    this.box.on('click', '.bj-up', function () { var r = $(this).closest('.bj-row'); r.prev().before(r); self.sync(); });
    this.box.on('click', '.bj-dn', function () { var r = $(this).closest('.bj-row'); r.next().after(r); self.sync(); });
    if ($.fn.sortable) {
      this.box.sortable({handle: '.bj-hd', placeholder: 'bj-ph', forcePlaceholderSize: true, update: function () { self.sync(); }});
    }
  }
  Rep.prototype.add = function (vals) {
    var self = this, row = $('<div class="bj-row"><span class="bj-hd" title="ধরে টেনে সাজান">☰</span><div class="bj-cells"></div><div class="bj-acts"><button type="button" class="bj-up" title="উপরে">↑</button><button type="button" class="bj-dn" title="নিচে">↓</button><button type="button" class="bj-del" title="মুছুন">✕</button></div></div>');
    var cells = row.find('.bj-cells');
    this.cols.forEach(function (c, i) { cells.append(buildCell(c, vals[i] == null ? '' : vals[i], self.span[i] || 2)); });
    this.box.append(row);
    return row;
  };
  Rep.prototype.fill = function (rows) {
    var self = this;
    this.box.empty();
    rows.forEach(function (r) { self.add(r); });
    this.empty();
  };
  Rep.prototype.empty = function () {
    this.box.find('.bj-empty').remove();
    if (!this.box.children('.bj-row').length) {
      this.box.append('<div class="bj-empty">এখনো কিছু নেই — নিচের বাটনে চাপ দিয়ে যোগ করুন।</div>');
    }
  };
  Rep.prototype.rows = function () {
    var self = this, out = [];
    this.box.children('.bj-row').each(function () {
      var cells = $(this).find('.bj-cell'), vals = [];
      self.cols.forEach(function (c, i) { vals.push(clean(cellValue(c, cells.eq(i)))); });
      out.push(vals);
    });
    return out;
  };
  Rep.prototype.sync = function () {
    var type = this.type, lines = [], imgs = [];
    this.rows().forEach(function (v) {
      /* ট্রাস্ট লাইনে আইকন মুছলেও লেখা হারাবে না — ডিফল্ট আইকন বসে */
      if (type === 'strip' && !v[0] && v[1]) { v[0] = '✔️'; }
      if (!v[0] || ((type === 'packs' || type === 'xprods') && !(parseInt(en(v[0]), 10) > 0))) { return; }
      lines.push(v.join('|'));
      if (type === 'products') { imgs.push(v[3] || ''); }
    });
    this.ser.val(lines.join('\n'));
    if (type === 'products') {
      this.el.find('.bj-imgslot').each(function () { $(this).val(imgs[parseInt($(this).data('i'), 10) - 1] || ''); });
    }
    this.empty();
    markDirty();
  };
  var reps = [];
  $('.bj-rep').each(function () { var r = new Rep(this); r.el.data('rep', r); reps.push(r); });

  /* ---------- ডিফল্টে ফেরান ---------- */
  root.on('click', '.bj-reset', function () {
    var card = $(this).closest('.bj-card');
    if (!window.confirm('এই কার্ডের সব সেটিং ডিফল্টে ফিরে যাবে। (সেভ না করা পর্যন্ত কিছু বদলাবে না) ঠিক আছে?')) { return; }
    card.find('[data-def]').each(function () {
      var el = $(this), d = el.attr('data-def');
      if (el.is(':checkbox')) { el.prop('checked', d === '1'); }
      else if (el.hasClass('bc')) { setColor(el.attr('id').slice(3), d); }
      else if (el.hasClass('bi')) { el.val(d).closest('.bj-img').find('img').attr('src', d).css('visibility', d ? 'visible' : 'hidden'); }
      else { el.val(d); }
      el.trigger('input').trigger('change');
    });
    card.find('.bj-rep').each(function () {
      var r = $(this).data('rep');
      if (r) { r.fill($(this).data('def-rows') || []); r.sync(); }
    });
    preview(); badges(); markDirty();
  });

  /* ---------- সেভ, ডার্টি, সতর্কতা ---------- */
  form.on('input change', 'input,textarea,select', function () { markDirty(); });
  form.on('submit', function (e) {
    reps.forEach(function (r) { r.sync(); });
    var bad = 0, first = null;
    form.find('input[data-v]').each(function () { if (!check($(this))) { bad++; first = first || $(this); } });
    if (bad && !window.confirm(bad + 'টি ফিল্ডে সমস্যা আছে (লাল চিহ্নিত)। তবুও সেভ করবেন?')) {
      e.preventDefault();
      var pane = first.closest('.bj-pane').data('pane');
      if (pane && !root.hasClass('bj-wiz')) { showTab(pane); }
      first.focus();
      return false;
    }
    dirty = false;
  });
  $(window).on('beforeunload', function () { if (dirty) { return 'সেভ না করা পরিবর্তন হারিয়ে যাবে।'; } });
  $('.bj-toast').on('animationend', function () { $(this).remove(); });

  /* ---------- সেটআপ উইজার্ড ---------- */
  var step = 1, total = 4;
  var MSG = {
    1: 'ধাপ ১/৪ — আপনার দোকানের নাম, ফোন নম্বর ও ডেলিভারি চার্জ দিন।',
    2: 'ধাপ ২/৪ — হিরো লেখা ও বীজের কার্ড ঠিক করুন। ছবি, নাম, বিবরণ সব এখানেই।',
    3: 'ধাপ ৩/৪ — Facebook Pixel ও Access Token বসান। এখন না থাকলে ফাঁকা রেখে এগিয়ে যান, পরে "ট্র্যাকিং" ট্যাবে করা যাবে।',
    4: 'ধাপ ৪/৪ — প্রায় শেষ! সেভ করে একটা টেস্ট অর্ডার দিয়ে দেখে নিন।'
  };
  function wizGo(n) {
    step = Math.max(1, Math.min(total, n));
    root.attr('data-step', step);
    $('.bj-steps span').each(function () {
      var s = parseInt($(this).data('s'), 10);
      $(this).toggleClass('on', s === step).toggleClass('done', s < step);
    });
    $('#bj-wizmsg').text(MSG[step]);
    $('#bj-wprev').toggle(step > 1);
    $('#bj-wnext').text(step === total ? '✅ সেভ করে শেষ করুন' : 'পরের ধাপ →');
    window.scrollTo({top: 0});
  }
  function wizEnd() {
    root.removeClass('bj-wiz').attr('data-wiz', '0');
    showTab('dash');
  }
  if (root.hasClass('bj-wiz')) {
    wizGo(1);
    $('#bj-wnext').on('click', function () {
      if (step < total) { wizGo(step + 1); return; }
      $('#bj-wizdone').val('1');
      /* সাবমিট বাটনের নাম "submit" হওয়ায় form.submit() কাজ করে না — তাই বাটনেই ক্লিক (ভ্যালিডেশনও চলবে) */
      $('#bj-submit').trigger('click');
    });
    $('#bj-wprev').on('click', function () { wizGo(step - 1); });
    $('#bj-wskip').on('click', function (e) {
      e.preventDefault();
      $.post(D.ajax, {action: 'bijf_ui_wiz', nonce: D.nonce});
      wizEnd();
    });
  }

  /* ---------- শুরু ---------- */
  preview(); badges();
  setTimeout(function () { ready = true; }, 300);
})(jQuery);
