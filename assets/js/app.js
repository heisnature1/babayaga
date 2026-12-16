/* BABAYAGA E-GAMES — UI behaviour (jQuery + AJAX) */
(function ($) {
  'use strict';
  const BASE = window.BB_BASE || '';
  const CSRF = $('meta[name="csrf"]').attr('content');
  $.ajaxSetup({ headers: { 'X-CSRF-Token': CSRF, 'X-Requested-With': 'XMLHttpRequest' } });
  const esc = s => $('<div>').text(s == null ? '' : String(s)).html();

  // Sidebar (mobile)
  $(document).on('click', '.burger', () => $('body').toggleClass('side-open'));
  $(document).on('click', '.main', e => { if ($('body').hasClass('side-open') && !$(e.target).closest('.burger').length) $('body').removeClass('side-open'); });

  // Alerts
  $(document).on('click', '.bb-alert-x', function () { $(this).closest('.bb-alert').fadeOut(150); });

  // Modals: <button data-modal="#id">
  $(document).on('click', '[data-modal]', function (e) { e.preventDefault(); $($(this).data('modal')).addClass('open'); });
  $(document).on('click', '.modal-x, [data-close]', function () { $(this).closest('.modal').removeClass('open'); });
  $(document).on('click', '.modal', function (e) { if (e.target === this) $(this).removeClass('open'); });
  $(document).on('keydown', e => { if (e.key === 'Escape') $('.modal.open').removeClass('open'); });

  // Confirmations
  $(document).on('submit', 'form[data-confirm]', function (e) { if (!confirm($(this).data('confirm'))) e.preventDefault(); });

  // Auto-submit filters
  $(document).on('change', 'form.auto-submit select, form.auto-submit input[type=date]', function () { $(this).closest('form').trigger('submit'); });

  // Countdowns: <span data-countdown="2026-12-06T10:00:00Z">
  function tick() {
    $('[data-countdown]').each(function () {
      const t = new Date($(this).data('countdown')).getTime() - Date.now();
      if (t <= 0) { $(this).text($(this).data('done') || 'LIVE NOW'); return; }
      const d = Math.floor(t / 864e5), h = Math.floor(t % 864e5 / 36e5), m = Math.floor(t % 36e5 / 6e4), s = Math.floor(t % 6e4 / 1e3);
      const p = n => String(n).padStart(2, '0');
      $(this).text(d > 0 ? `${d}d ${p(h)}:${p(m)}:${p(s)}` : `${p(h)}:${p(m)}:${p(s)}`);
    });
  }
  tick(); setInterval(tick, 1000);

  // OTP boxes
  $(document).on('input', '.otp-inputs input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 1);
    if (this.value) $(this).next('input').trigger('focus');
    $('#otp').val($('.otp-inputs input').map((i, el) => el.value).get().join(''));
  });
  $(document).on('keydown', '.otp-inputs input', function (e) { if (e.key === 'Backspace' && !this.value) $(this).prev('input').trigger('focus'); });
  $(document).on('paste', '.otp-inputs input', function (e) {
    const d = (e.originalEvent.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
    if (!d) return; e.preventDefault();
    $('.otp-inputs input').each((i, el) => { el.value = d[i] || ''; });
    $('#otp').val(d);
  });

  // Notifications dropdown
  const icons = { payment: 'credit-card', registration: 'ticket-perforated', match: 'controller', result: 'flag', prize: 'trophy', withdrawal: 'cash-stack', dispute: 'exclamation-diamond', achievement: 'award', tournament: 'calendar-event', leaderboard: 'bar-chart', promo: 'gift' };
  $(document).on('click', '#notifBtn', function (e) {
    e.stopPropagation();
    const $m = $('#notifMenu').toggleClass('open');
    if (!$m.hasClass('open')) return;
    $('#notifList').html('<div class="empty">Loading…</div>');
    $.getJSON(BASE + '/api/notifications.php', r => {
      if (!r.items.length) { $('#notifList').html('<div class="empty"><i class="bi bi-bell-slash"></i>No notifications yet</div>'); return; }
      $('#notifList').html(r.items.map(n => `<a class="notif ${n.is_read == 0 ? 'unread' : ''}" href="${esc(n.link ? BASE + '/' + n.link : '#')}" style="color:inherit">
        <div class="n-ic"><i class="bi bi-${icons[n.type] || 'bell'}"></i></div><div><b>${esc(n.title)}</b><p>${esc(n.body)}</p><small class="muted">${esc(n.ago)}</small></div></a>`).join(''));
    });
  });
  $(document).on('click', '#markAllRead', function (e) {
    e.preventDefault();
    $.post(BASE + '/api/notifications.php', { action: 'read_all' }, () => { $('#notifBtn .dot').remove(); $('#notifList .notif').removeClass('unread'); });
  });
  $(document).on('click', e => { if (!$(e.target).closest('.dropdown').length) $('.dropdown-menu').removeClass('open'); });

  // Poll notifications & online count
  function poll() {
    if (!$('#notifBtn').length) return;
    $.getJSON(BASE + '/api/notifications.php?count=1', r => {
      const $b = $('#notifBtn'); $b.find('.dot').remove();
      if (r.unread > 0) $b.append(`<span class="dot">${r.unread > 99 ? '99+' : r.unread}</span>`);
      if (r.online != null) $('#onlineCount').text(Number(r.online).toLocaleString());
    });
  }
  setInterval(poll, 30000);

  // Payment status polling (server is the source of truth)
  const $ps = $('#payStatus');
  if ($ps.length) {
    const ref = $ps.data('ref'); let tries = 0;
    const check = () => $.getJSON(BASE + '/api/payment-status.php', { ref }, r => {
      if (r.status === 'success') { window.location = r.redirect; return; }
      if (r.status === 'failed') { $ps.html(`<div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span>Payment failed: ${esc(r.reason || 'declined')}</span></div><a class="btn btn-ghost" href="${esc(r.back)}">Try again</a>`); return; }
      if (++tries < 120) setTimeout(check, 2500);
    });
    check();
  }

  // Tournament fee calculator for admin form
  function calcPrize() {
    const $f = $('#tForm'); if (!$f.length) return;
    const fee = +$f.find('[name=entry_fee]').val() || 0, max = +$f.find('[name=max_participants]').val() || 0;
    const pp = +$f.find('[name=prize_pct]').val() || 0, pl = +$f.find('[name=platform_pct]').val() || 0, sp = +$f.find('[name=sponsor_prize]').val() || 0;
    const gross = fee * max, pool = gross * pp / 100 + sp, plat = gross * pl / 100, res = gross - gross * pp / 100 - plat;
    const split = String($f.find('[name=prize_split]').val()).split(',').map(Number).filter(x => x > 0);
    const sum = split.reduce((a, b) => a + b, 0);
    const f = n => 'GH₵' + n.toFixed(2);
    let html = `<div><span>Gross at full capacity</span><b>${f(gross)}</b></div><div><span>Prize pool (${pp}%${sp ? ' + sponsor' : ''})</span><b class="gold">${f(pool)}</b></div>
      <div><span>Platform (${pl}%)</span><b>${f(plat)}</b></div><div><span>Payment costs & reserve</span><b>${f(res)}</b></div>`;
    split.forEach((s, i) => { html += `<div><span>${i + 1}${['st', 'nd', 'rd'][i] || 'th'} place (${s}%)</span><b>${f(pool * s / 100)}</b></div>`; });
    if (pp + pl > 100) html += '<div class="red">Prize % + platform % cannot exceed 100%</div>';
    if (Math.abs(sum - 100) > 0.01) html += `<div class="red">Prize split must total 100% (now ${sum}%)</div>`;
    $('#prizeCalc').html(html);
  }
  $(document).on('input change', '#tForm input, #tForm select', calcPrize); calcPrize();

  // Image preview
  $(document).on('change', 'input[type=file][data-preview]', function () {
    const f = this.files[0]; if (!f || !f.type.startsWith('image/')) return;
    $($(this).data('preview')).attr('src', URL.createObjectURL(f)).removeClass('hide');
  });
})(jQuery);
