// News & Events page: renders assets/data/articles.json and events.json into the grids.
// Shared by the Indonesian page and the English page under /en/ (language comes from <html lang>).
(function () {
  var IS_EN = document.documentElement.lang === 'en';

  function escapeHtml(str) {
    var d = document.createElement('div');
    d.textContent = str == null ? '' : str;
    return d.innerHTML;
  }
  function isVideoPath(path) {
    return /\.(mp4|webm|mov)$/i.test(path);
  }
  function resolveMediaPath(path) {
    if (/^(https?:)?\/\//i.test(path) || path.charAt(0) === '/') return path;
    return '/' + path;
  }
  // Only plain web/mail/relative links are allowed as an event's call-to-action target.
  function safeUrl(url) {
    url = String(url || '').trim();
    return /^(https?:\/\/|mailto:|\/)/i.test(url) ? url : '';
  }
  function pick(item, key) {
    return IS_EN ? (item[key + '_en'] || item[key]) : item[key];
  }
  function thumbHtml(item, fallbackEmoji) {
    if (item.image) {
      var media = escapeHtml(resolveMediaPath(item.image));
      if (isVideoPath(item.image)) {
        return '<div class="thumb-block"><video src="' + media + '" muted loop autoplay playsinline></video></div>';
      }
      return '<div class="thumb-block"><img src="' + media + '" alt="' + escapeHtml(pick(item, 'title')) + '"></div>';
    }
    var a = escapeHtml(item.phA || '#4B60AC');
    var b = escapeHtml(item.phB || '#8A9BE0');
    return '<div class="thumb-block" style="--ph-a:' + a + ';--ph-b:' + b + ';">' + escapeHtml(item.emoji || fallbackEmoji) + '</div>';
  }

  fetch('/assets/data/articles.json')
    .then(function (r) { return r.json(); })
    .then(function (articles) {
      var grid = document.getElementById('news-grid');
      var empty = document.getElementById('news-empty');
      if (!articles.length) { empty.style.display = 'block'; return; }
      var base = IS_EN ? '/en/article.html' : '/article.html';
      grid.innerHTML = articles.map(function (a) {
        return '<div class="news-card">' +
          thumbHtml(a, '📰') +
          '<div class="body">' +
            '<span class="date">' + escapeHtml(pick(a, 'date')) + '</span>' +
            '<h4>' + escapeHtml(pick(a, 'title')) + '</h4>' +
            '<p>' + escapeHtml(pick(a, 'excerpt')) + '</p>' +
            '<a href="' + base + '?slug=' + encodeURIComponent(a.slug) + '" class="rlink">' + (IS_EN ? 'Read more →' : 'Baca selengkapnya →') + '</a>' +
          '</div>' +
        '</div>';
      }).join('');
    })
    .catch(function () { document.getElementById('news-empty').style.display = 'block'; });

  fetch('/assets/data/events.json')
    .then(function (r) { return r.json(); })
    .then(function (events) {
      var grid = document.getElementById('event-grid');
      var empty = document.getElementById('events-empty');
      if (!events.length) { empty.style.display = 'block'; return; }
      grid.innerHTML = events.map(function (e) {
        var ctaText = pick(e, 'ctaLabel') || (IS_EN ? 'Register now →' : 'Daftar sekarang →');
        var url = safeUrl(e.ctaUrl);
        var cta = url
          ? '<a href="' + escapeHtml(url) + '" target="_blank" rel="noopener" class="rlink">' + escapeHtml(ctaText) + '</a>'
          : '<span class="rlink">' + escapeHtml(ctaText) + '</span>';
        return '<div class="event-card">' +
          thumbHtml(e, '📅') +
          '<div class="body">' +
            '<span class="date">' + escapeHtml(pick(e, 'date')) + '</span>' +
            '<h4>' + escapeHtml(pick(e, 'title')) + '</h4>' +
            '<div class="evmeta"><span>📍 ' + escapeHtml(pick(e, 'location')) + '</span><span>🕒 ' + escapeHtml(pick(e, 'duration')) + '</span></div>' +
            '<p>' + escapeHtml(pick(e, 'excerpt')) + '</p>' +
            cta +
          '</div>' +
        '</div>';
      }).join('');
    })
    .catch(function () { document.getElementById('events-empty').style.display = 'block'; });
})();
