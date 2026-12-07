// Single-article page: looks the article up by ?slug= in assets/data/articles.json and fills in
// the page content plus the SEO/social tags (title, description, canonical, hreflang, JSON-LD).
// Shared by the Indonesian page and the English page under /en/ (language comes from <html lang>).
(function () {
  var IS_EN = document.documentElement.lang === 'en';
  var ORIGIN = 'https://www.nufaglobaledu.com';

  function qs(name) {
    return new URLSearchParams(window.location.search).get(name);
  }
  function escapeHtml(str) {
    var d = document.createElement('div');
    d.textContent = str == null ? '' : str;
    return d.innerHTML;
  }
  function resolveMediaPath(path) {
    if (/^(https?:)?\/\//i.test(path) || path.charAt(0) === '/') return path;
    return '/' + path;
  }
  var ID_MONTHS = {
    januari: '01', februari: '02', maret: '03', april: '04', mei: '05', juni: '06',
    juli: '07', agustus: '08', september: '09', oktober: '10', november: '11', desember: '12'
  };
  function toIsoDate(dateStr) {
    dateStr = (dateStr || '').trim();
    if (!dateStr) return '';
    var m = /^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/.exec(dateStr);
    if (m && ID_MONTHS[m[2].toLowerCase()]) {
      return m[3] + '-' + ID_MONTHS[m[2].toLowerCase()] + '-' + (m[1].length === 1 ? '0' + m[1] : m[1]);
    }
    var d = new Date(dateStr);
    if (isNaN(d.getTime())) return '';
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  function setAttr(id, attr, value) {
    var el = document.getElementById(id);
    if (el) el.setAttribute(attr, value);
  }

  var slug = qs('slug');
  var thumbEl = document.getElementById('art-thumb');
  var bodyEl = document.getElementById('art-body');
  var notFoundEl = document.getElementById('art-notfound');

  function showNotFound() {
    thumbEl.style.display = 'none';
    bodyEl.style.display = 'none';
    notFoundEl.style.display = 'block';
  }

  fetch('/assets/data/articles.json')
    .then(function (r) { return r.json(); })
    .then(function (articles) {
      var art = articles.find(function (a) { return a.slug === slug; });
      if (!art) { showNotFound(); return; }

      var title = (IS_EN && art.title_en) || art.title;
      var excerpt = (IS_EN && art.excerpt_en) || art.excerpt;
      var category = (IS_EN && art.category_en) || art.category || (IS_EN ? 'News' : 'Berita');
      var date = (IS_EN && art.date_en) || art.date || '';
      var content = (IS_EN && art.content_en && art.content_en.length ? art.content_en : art.content) || [];

      var pageTitle = title + ' — NUFA Global Education';
      var desc = excerpt || title;
      var idUrl = ORIGIN + '/article?slug=' + encodeURIComponent(art.slug);
      var enUrl = ORIGIN + '/en/article?slug=' + encodeURIComponent(art.slug);
      var canonicalUrl = IS_EN ? enUrl : idUrl;
      var imageUrl = art.image
        ? new URL(resolveMediaPath(art.image), window.location.href).href
        : ORIGIN + '/assets/og-default.jpg';

      document.title = pageTitle;
      setAttr('meta-description', 'content', desc);
      setAttr('canonical-link', 'href', canonicalUrl);
      setAttr('hreflang-id', 'href', idUrl);
      setAttr('hreflang-en', 'href', enUrl);
      setAttr('hreflang-default', 'href', idUrl);
      setAttr(IS_EN ? 'lang-switch-id' : 'lang-switch-en', 'href',
        (IS_EN ? '/article?slug=' : '/en/article?slug=') + encodeURIComponent(art.slug));
      setAttr('og-title', 'content', pageTitle);
      setAttr('og-description', 'content', desc);
      setAttr('og-url', 'content', canonicalUrl);
      setAttr('og-image', 'content', imageUrl);
      setAttr('twitter-title', 'content', pageTitle);
      setAttr('twitter-description', 'content', desc);

      var ld = document.createElement('script');
      ld.type = 'application/ld+json';
      ld.textContent = JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'NewsArticle',
        headline: title,
        description: desc,
        image: [imageUrl],
        datePublished: toIsoDate(date) || undefined,
        author: { '@type': 'Organization', name: 'NUFA Global Education' },
        publisher: {
          '@type': 'Organization',
          name: 'NUFA Global Education',
          logo: { '@type': 'ImageObject', url: ORIGIN + '/assets/logo.png' }
        },
        mainEntityOfPage: { '@type': 'WebPage', '@id': canonicalUrl }
      });
      document.head.appendChild(ld);

      document.getElementById('bc-title').textContent = title;
      document.getElementById('art-category').textContent = category;
      document.getElementById('art-title').textContent = title;
      document.getElementById('art-date').textContent = date;

      if (art.image) {
        thumbEl.innerHTML = '<img src="' + escapeHtml(resolveMediaPath(art.image)) + '" alt="' + escapeHtml(title) + '">';
      } else {
        thumbEl.style.setProperty('--ph-a', art.phA || '#4B60AC');
        thumbEl.style.setProperty('--ph-b', art.phB || '#8A9BE0');
        thumbEl.textContent = art.emoji || '📰';
      }

      bodyEl.innerHTML = content.map(function (para) {
        return '<p>' + escapeHtml(para) + '</p>';
      }).join('');
    })
    .catch(showNotFound);
})();
