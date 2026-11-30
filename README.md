# Studio Luminelli: luminelli.ch

Vcard-style landing page for Studio Luminelli (Basel). Plain HTML, CSS and a few lines of JS.
No build step, no cookies, no third-party requests. First draft, built from the mockups
`docs/mockup-mobile.png` and `docs/mockup-desktop-1440.png` and the Studio Luminelli design system (Cormorant Italic, black on
white, one blue `#2937F6`).

## Structure

```
index.html              landing page (mockup text, contact, JSON-LD)
impressum.html          Impressum and privacy notes
404.html                error page (root-absolute paths, correct on the live domain only)
assets/css/site.css     all styles, tokens on :root
assets/js/site.js       copies the e-mail address on click of a mail link (optional enhancement)
assets/fonts/           Cormorant Italic 400 + 700 (latin subset, woff2) + OFL licence
assets/img/             logo.svg (+ logo.png for structured data), favicons, og-image.jpg
robots.txt, sitemap.xml, llms.txt, site.webmanifest, .htaccess
docs/                   mockups (blocked from the web by .htaccess, don't deploy)
_archiv/                the old one-pager (Projektor, PHP API, legal stubs); git-ignored, never deploy
```

## Layout

- **Mobile (< 760 px):** the mockup. Drawn at 402 px with 25 px type; below that width everything
  scales with the viewport (spacing in `em`), so every phone shows the mockup's line breaks.
- **Tablet and desktop (≥ 760 px):** a letter, as in the desktop mockup (1440 x 900). Text column left of centre (18 em), logo top right,
  sender details bottom right, level with the call to action. Type grows from 25 to 34 px.

## Local (XAMPP)

Open <http://localhost/luminelli/>. All paths are relative, so the site works in the subfolder and at
the domain root. Exception: `404.html` and `ErrorDocument` use root-absolute paths.

## Deployment

1. Upload everything **except** `_archiv/`, `docs/`, `.git/`, `.claude/`, `README.md`.
2. Remove the old files from the server: `projektor.html`, `agb.html`, `datenschutz.html`,
   `auftragsverarbeitung.html`, `api/`, `vendor/`, `assets/css/styles.css`, `assets/js/main.js`,
   old hero images and fonts. `.htaccess` redirects the old page URLs (301).
3. If the Projektor ran on the server: disable its webhook in the Anthropic Console and the
   `entwurf.luminelli.ch` subdomain if no longer needed.
4. Submit `https://luminelli.ch/sitemap.xml` in Google Search Console and Bing Webmaster Tools.
   Check the JSON-LD with the Rich Results Test and the share preview with a social debugger.

### Cache busting

CSS/JS/fonts are cached for one year. After changing `site.css` or `site.js`, bump `?v=N` (now 2) in all
HTML files (not needed for `404.html` unless its CSS changes).

## Keeping facts consistent (SEO/GEO)

Name, address, phone, e-mail and the description of the offer appear in: the visible HTML, the
JSON-LD in `index.html`, `impressum.html`, `llms.txt` and the meta/OG tags. Change them everywhere
together. A Google Business Profile with the same name, address and phone helps local search.
