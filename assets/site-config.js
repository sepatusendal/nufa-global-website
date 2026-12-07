/* ============================================
   NUFA GLOBAL EDUCATION — Site Config
   Edit the values below to swap media without touching any HTML.
   Each media field accepts either a local path (e.g. "/assets/video/hero-loop.mp4")
   or a full URL to a video hosted elsewhere (e.g. a CDN / direct .mp4 link).
   After editing, just re-upload this one file — no other changes needed.
   ============================================ */
window.SITE_CONFIG = {
  // Full-bleed cinematic background video on the homepage hero.
  // Uses a root-absolute path (leading /) so it resolves correctly from
  // both the Indonesian pages at the site root and the English pages
  // under /en/ that share this same config file.
  // The ?v= is a cache-buster: browsers keep hero videos for up to 30 days, so bump it
  // whenever the file is replaced under the same name.
  heroVideoUrl: '/assets/video/hero-loop.mp4?v=4',
  // Smaller portrait crop used on phones (screens up to 720px wide). Leave empty to use the
  // main video everywhere.
  heroVideoMobileUrl: '/assets/video/hero-loop-mobile.mp4?v=1',
  // Optional still frame shown while the hero video loads, and kept as the hero background
  // for visitors who prefer reduced motion or have data-saver turned on. Left blank until a
  // poster JPG exists; do not point it at a missing file (every page load would log a 404).
  heroVideoPoster: '',

  // Video opened by the "Tonton Video Profil" / "Watch Profile Video" button in the hero.
  // Leave it empty to hide the button. Once the file exists (for example
  // '/assets/video/company-profile.mp4'), put the path here and the button comes back.
  companyProfileVideoUrl: '',

  // Optional privacy-friendly analytics (Plausible, no cookies). Put the site's domain
  // here (e.g. 'nufaglobaledu.com') once a Plausible account exists; leave empty for none.
  // When it is on, clicks on WhatsApp links and contact-form submits are recorded as events.
  plausibleDomain: '',
};
