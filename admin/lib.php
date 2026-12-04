<?php
/* Studio Luminelli admin: content storage and static build.
   Content lives in content/site.json. build() writes the static pages from it.
   Runs only under PHP's built-in server (admin/start.command) or the CLI, never on the live host. */

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' && PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const ROOT = __DIR__ . '/..';
const CONTENT_FILE = ROOT . '/content/site.json';

function load_content(): array
{
    return json_decode((string) file_get_contents(CONTENT_FILE), true, 512, JSON_THROW_ON_ERROR);
}

function save_content(array $c): void
{
    $json = json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    file_put_contents(CONTENT_FILE, $json . "\n", LOCK_EX);
}

/* ---------- Text helpers ---------- */

function e(string $s): string
{
    return htmlspecialchars($s, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8'); // attributes always use double quotes
}

/** Light markup for copy: **Betonung**, {nicht trennen}, ~ = geschütztes Leerzeichen, Enter = Zeilenumbruch. */
function md(string $s): string
{
    $h = e(trim(str_replace("\r\n", "\n", $s)));
    $h = preg_replace('/[ \t]*\n[ \t]*/', "<br>\n", $h); // a new line in a text box is a new line on the page
    $h = preg_replace('/\*\*(.+?)\*\*/u', '<strong class="em">$1</strong>', $h);
    $h = preg_replace('/\{(.+?)\}/u', '<span class="nowrap">$1</span>', $h);
    return str_replace('~', '&nbsp;', $h);
}

/** Plain text for meta tags and JSON: markup removed. */
function plain(string $s): string
{
    $s = str_replace(['**', '{', '}', '~'], ['', '', '', ' '], $s);
    return trim(preg_replace('/\s*\n\s*/', ' ', $s)); // line breaks are for the page only
}

function lines(string $s): array
{
    return array_values(array_filter(array_map('trim', explode("\n", $s)), 'strlen'));
}

function phone_href(string $phone): string
{
    return preg_replace('/[^+0-9]/', '', $phone);
}

function phone_html(string $phone): string
{
    return str_replace(' ', '&nbsp;', e($phone));
}

function slugify(string $s): string
{
    $s = mb_strtolower($s);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'à' => 'a']);
    $s = preg_replace('/^für\s+/u', '', $s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'loesung';
}

function json_ld(array $data): string
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $json = preg_replace('/^/m', '  ', $json);
    return "  <script type=\"application/ld+json\">\n" . $json . "\n  </script>\n";
}

/* ---------- Shared page parts ---------- */

/** "Für KMU" -> "KMU": the audience word that gets the red underline. */
function audience(array $sol): string
{
    return preg_replace('/^für\s+/iu', '', trim($sol['tile_title']));
}

/** "Lösungen für <u>KMU</u>": the audience word carries a hand-drawn red line (three shapes, by position). */
function solution_heading(array $sol, int $i): string
{
    $n = $i % 3 + 1;
    return 'Lösungen für <span class="swoosh swoosh-' . $n . '">' . md(audience($sol)) . '</span>';
}

/**
 * <head> for all pages.
 * $p: base ('' or '../' or '/'), path (URL path), title, title_html, description, description_html,
 *     og_title, og_description, og_image_alt, robots, extra (raw), jsonld (raw)
 */
function head(array $c, array $p): string
{
    $p += ['extra' => '', 'jsonld' => '', 'robots' => 'index, follow', 'description' => '', 'description_html' => ''];
    $f = $c['facts'];
    $v = (int) $c['settings']['asset_version'];
    $b = $p['base'];
    $url = rtrim($f['url'], '/') . '/' . $p['path'];
    $og_title = e($p['og_title'] ?? $p['title']);
    $og_desc = e($p['og_description'] ?? $p['description']);
    $alt = e($p['og_image_alt'] ?? $f['name']);
    $site = rtrim($f['url'], '/');
    $meta = $p['description_html'] !== '' ? "  <meta name=\"description\" content=\"{$p['description_html']}\">\n  <link rel=\"canonical\" href=\"$url\">\n" : '';
    $og = $p['robots'] === 'noindex' ? '' : <<<HTML

  <meta property="og:type" content="website">
  <meta property="og:locale" content="de_CH">
  <meta property="og:site_name" content="{$f['name']}">
  <meta property="og:url" content="$url">
  <meta property="og:title" content="$og_title">
  <meta property="og:description" content="$og_desc">
  <meta property="og:image" content="$site/assets/img/og-image.jpg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="$alt">
  <meta name="twitter:card" content="summary_large_image">

HTML;
    return <<<HTML
<!DOCTYPE html>
<html lang="de-CH">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>{$p['title_html']}</title>
$meta  <meta name="robots" content="{$p['robots']}">
{$p['extra']}  <meta name="theme-color" content="#e3efff">
  <meta name="format-detection" content="telephone=no">

  <link rel="preload" href="{$b}assets/fonts/quicksand-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="{$b}assets/fonts/farro-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{$b}assets/css/site.css?v=$v">
  <script src="{$b}assets/js/site.js?v=$v" defer></script>

  <link rel="icon" href="{$b}assets/img/favicon.svg" type="image/svg+xml">
  <link rel="icon" href="{$b}assets/img/favicon-32.png" sizes="32x32" type="image/png">
  <link rel="apple-touch-icon" href="{$b}assets/img/apple-touch-icon.png">
  <link rel="manifest" href="{$b}site.webmanifest">
$og{$p['jsonld']}</head>

HTML;
}

/** Top bar: logo, desktop navigation, phone. $b = base path, $home = link to the start page. */
function site_header(array $c, string $b, string $home): string
{
    $f = $c['facts'];
    return "  <a class=\"skip\" href=\"#inhalt\">Zum Inhalt springen</a>\n"
        . "  <header class=\"top\">\n    <div class=\"wrap top-inner\">\n"
        . "      <a class=\"brand\" href=\"$home\" aria-label=\"" . e($f['name']) . ", zur Startseite\"><img src=\"{$b}assets/img/logo-fredoka-dot.svg\" width=\"103\" height=\"73\" alt=\"\"></a>\n"
        . "      <nav class=\"top-nav\" aria-label=\"Hauptnavigation\">\n"
        . "        <a href=\"{$home}#vorteil\">Ihr Vorteil</a>\n"
        . "        <a href=\"{$home}#loesungen\">Lösungen</a>\n"
        . "        <a href=\"{$home}#arbeitsweise\">Arbeitsweise</a>\n"
        . "      </nav>\n"
        . "      <div class=\"top-contact\">\n"
        . "        <a class=\"phone\" href=\"tel:" . phone_href($f['phone']) . "\"><img src=\"{$b}assets/img/phone.svg\" width=\"16\" height=\"16\" alt=\"\">" . phone_html($f['phone']) . "</a>\n"
        . top_mail($f, $b)
        . "      </div>\n"
        . "    </div>\n  </header>\n\n";
}

/** Header e-mail with mail icon (mobile only, see site.css). */
function top_mail(array $f, string $b): string
{
    $addr = e($f['header_email'] ?? '');
    if ($addr === '') return '';
    return "        <a class=\"mail\" href=\"mailto:$addr\" data-copy=\"$addr\"><img src=\"{$b}assets/img/mail.svg\" width=\"16\" height=\"16\" alt=\"\">$addr</a>\n";
}

function mailto(array $c): string
{
    $f = $c['facts'];
    return 'mailto:' . e($f['email']) . '?subject=' . rawurlencode($c['home']['mail_subject']);
}

/** Closing invitation before the footer. */
function cta_band(array $c, string $heading, string $text, string $link): string
{
    $mail = e($c['facts']['email']);
    $f = $c['facts'];
    return "    <section class=\"cta-band\" aria-labelledby=\"kontakt-titel\">\n      <div class=\"wrap cta-inner\">\n"
        . "        <img class=\"cta-stars\" src=\"" . '%BASE%' . "assets/img/squiggle-stars.svg\" width=\"112\" height=\"30\" alt=\"\">\n"
        . "        <h2 id=\"kontakt-titel\" class=\"title-l\">" . md($heading) . "</h2>\n"
        . "        <p>" . md($text) . "</p>\n"
        . "        <p class=\"buttons\"><a class=\"btn btn-primary\" href=\"" . mailto($c) . "\" data-copy=\"$mail\">" . md($link) . "</a>"
        . "<a class=\"btn btn-secondary\" href=\"tel:" . phone_href($f['phone']) . "\" aria-label=\"Anrufen: " . e($f['phone']) . "\">Anrufen</a></p>\n"
        . "        <p class=\"note\" role=\"status\" aria-live=\"polite\"></p>\n"
        . "      </div>\n    </section>\n\n";
}

function site_footer(array $c, string $b, string $home): string
{
    $f = $c['facts'];
    $mail = e($f['email']);
    $year = date('Y');
    $out = "  <footer class=\"site-footer\">\n    <div class=\"wrap footer-grid\">\n"
        . "      <div class=\"footer-brand\">\n"
        . "        <a href=\"$home\" aria-label=\"" . e($f['name']) . ", zur Startseite\"><img src=\"{$b}assets/img/logo-fredoka-dot.svg\" width=\"103\" height=\"73\" alt=\"\"></a>\n"
        . "        <p>Software auf Mass aus Basel. Persönlich, günstig und schnell umgesetzt.</p>\n"
        . "      </div>\n"
        . "      <div class=\"footer-col\">\n        <h2 class=\"footer-title\">Kontakt</h2>\n"
        . "        <address>\n          <p>" . e($f['name']) . "<br>" . e($f['owner']) . "<br>" . e($f['street']) . "<br>" . e($f['postal_code'] . ' ' . $f['city']) . "</p>\n"
        . "          <p><a href=\"tel:" . phone_href($f['phone']) . "\">" . phone_html($f['phone']) . "</a><br><a href=\"mailto:$mail\" data-copy=\"$mail\">$mail</a></p>\n"
        . "        </address>\n      </div>\n"
        . "      <nav class=\"footer-col\" aria-label=\"Lösungen\">\n        <h2 class=\"footer-title\">Lösungen</h2>\n        <ul>\n";
    foreach ($c['solutions'] as $s) {
        $out .= "          <li><a href=\"{$b}loesungen/" . e($s['slug']) . ".html\">" . md(audience($s)) . "</a></li>\n";
    }
    $out .= "        </ul>\n      </nav>\n"
        . "      <nav class=\"footer-col\" aria-label=\"Studio\">\n        <h2 class=\"footer-title\">Studio</h2>\n        <ul>\n"
        . "          <li><a href=\"{$home}#vorteil\">Ihr Vorteil</a></li>\n"
        . "          <li><a href=\"{$home}#arbeitsweise\">Arbeitsweise</a></li>\n"
        . "          <li><a href=\"{$b}impressum.html\">Impressum &amp; Datenschutz</a></li>\n"
        . "        </ul>\n      </nav>\n    </div>\n"
        . "    <div class=\"wrap footer-bottom\">\n      <p>© $year " . e($f['name']) . ", " . e($f['city']) . "</p>\n      <p>Ohne Cookies, ohne Tracking, gehostet in der Schweiz.</p>\n    </div>\n"
        . "  </footer>\n";
    return $out;
}

function webpage_ld(array $c, string $path, string $name, string $desc, string $modified): array
{
    $site = rtrim($c['facts']['url'], '/');
    return [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        '@id' => "$site/$path#webpage",
        'url' => "$site/$path",
        'name' => $name,
        'description' => $desc,
        'inLanguage' => 'de-CH',
        'isPartOf' => ['@id' => "$site/#website"],
        'about' => ['@id' => "$site/#studio"],
        'dateModified' => $modified,
    ];
}

/* ---------- Pages ---------- */

function render_home(array $c): string
{
    $f = $c['facts'];
    $h = $c['home'];
    $s = $h['seo'];
    $site = rtrim($f['url'], '/');
    $areas = array_map(
        fn($a) => ['@type' => in_array($a, ['Schweiz', 'Switzerland'], true) ? 'Country' : 'AdministrativeArea', 'name' => $a],
        lines($f['area_served'])
    );
    $ld = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'ProfessionalService',
                '@id' => "$site/#studio",
                'name' => $f['name'],
                'alternateName' => $f['alternate_name'],
                'url' => "$site/",
                'logo' => ['@type' => 'ImageObject', 'url' => "$site/assets/img/logo-fredoka-dot.png", 'width' => 412, 'height' => 292],
                'image' => "$site/assets/img/og-image.jpg",
                'description' => $f['description'],
                'email' => $f['email'],
                'telephone' => $f['phone'],
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => $f['street'],
                    'postalCode' => $f['postal_code'],
                    'addressLocality' => $f['city'],
                    'addressRegion' => $f['region'],
                    'addressCountry' => $f['country'],
                ],
                'areaServed' => $areas,
                'founder' => ['@id' => "$site/#owner"],
                'knowsAbout' => lines($f['knows_about']),
                'knowsLanguage' => 'de',
                'contactPoint' => [
                    '@type' => 'ContactPoint',
                    'contactType' => 'customer service',
                    'email' => $f['email'],
                    'telephone' => $f['phone'],
                    'availableLanguage' => 'de',
                ],
                'makesOffer' => [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => $f['service_name'],
                        'serviceType' => $f['service_type'],
                        'description' => $f['service_description'],
                        'audience' => ['@type' => 'BusinessAudience', 'audienceType' => $f['audience']],
                        'provider' => ['@id' => "$site/#studio"],
                    ],
                ],
            ],
            [
                '@type' => 'Person',
                '@id' => "$site/#owner",
                'name' => $f['owner'],
                'jobTitle' => $f['owner_role'],
                'worksFor' => ['@id' => "$site/#studio"],
            ],
            [
                '@type' => 'WebSite',
                '@id' => "$site/#website",
                'url' => "$site/",
                'name' => $f['name'],
                'inLanguage' => 'de-CH',
                'publisher' => ['@id' => "$site/#studio"],
            ],
            [
                '@type' => 'WebPage',
                '@id' => "$site/#webpage",
                'url' => "$site/",
                'name' => $s['title'],
                'description' => $s['description'],
                'inLanguage' => 'de-CH',
                'isPartOf' => ['@id' => "$site/#website"],
                'about' => ['@id' => "$site/#studio"],
                'primaryImageOfPage' => "$site/assets/img/og-image.jpg",
                'dateModified' => $h['modified'],
            ],
            [
                '@type' => 'ItemList',
                '@id' => "$site/#loesungen",
                'name' => plain($h['solutions_heading']),
                'itemListElement' => array_map(
                    fn($i, $sol) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $sol['title'], 'url' => "$site/loesungen/{$sol['slug']}.html"],
                    array_keys($c['solutions']),
                    $c['solutions']
                ),
            ],
        ],
    ];

    $extra = '  <meta name="author" content="' . e($f['owner']) . "\">\n"
        . '  <meta name="geo.region" content="' . e($f['geo_region']) . "\">\n"
        . '  <meta name="geo.placename" content="' . e($f['geo_placename']) . "\">\n";
    $out = head($c, [
        'base' => '', 'path' => '', 'title' => $s['title'], 'title_html' => e($s['title']),
        'description' => $s['description'], 'description_html' => e($s['description']),
        'og_title' => $s['og_title'], 'og_description' => $s['og_description'], 'og_image_alt' => $s['og_image_alt'],
        'robots' => 'index, follow, max-image-preview:large, max-snippet:-1', 'extra' => $extra, 'jsonld' => json_ld($ld),
    ]);
    $mail = e($f['email']);
    $out .= "<body>\n" . site_header($c, '', './') . "  <main id=\"inhalt\">\n";

    // Hero
    $img = $h['hero_image'];
    $out .= "    <section class=\"hero hero-home hero-photo\">\n"
        . "      <img class=\"hero-media\" src=\"assets/img/" . e($img['file']) . "-1400.jpg\" srcset=\"assets/img/" . e($img['file']) . "-800.jpg 800w, assets/img/" . e($img['file']) . "-1400.jpg 1388w\" sizes=\"(min-width: 1000px) 46vw, 100vw\" width=\"1388\" height=\"1001\" alt=\"" . e($img['alt']) . "\" fetchpriority=\"high\">\n"
        . "      <div class=\"wrap hero-inner\">\n        <div class=\"hero-text\">\n"
        . "          <p class=\"eyebrow\">" . md($h['eyebrow']) . "</p>\n"
        . "          <h1 class=\"title-hero\">" . md($h['h1']) . "</h1>\n";
    foreach ($h['paragraphs'] as $para) {
        if (trim($para) !== '') $out .= "          <p class=\"lead\">" . md($para) . "</p>\n";
    }
    $out .= "          <p class=\"buttons\"><a class=\"btn btn-primary\" href=\"#vorteil\">" . md($h['button_more']) . "</a>"
        . "<a class=\"btn btn-secondary\" href=\"" . mailto($c) . "\" data-copy=\"$mail\">" . md($h['button_contact']) . "</a></p>\n"
        . "          <p class=\"note\" role=\"status\" aria-live=\"polite\"></p>\n"
        . "        </div>\n"
        . "      </div>\n    </section>\n\n";

    // Promise bar
    $out .= "    <section class=\"promises\" aria-label=\"Was Sie erwarten dürfen\">\n      <ul class=\"wrap promise-list\">\n";
    foreach ($h['promises'] as $pr) {
        $out .= "        <li><img src=\"assets/img/icon-" . e($pr['icon']) . ".svg\" width=\"72\" height=\"64\" alt=\"\"><span>" . md($pr['title']) . "</span></li>\n";
    }
    $out .= "      </ul>\n    </section>\n\n";

    // Advantage + values
    $a = $h['advantage'];
    $out .= "    <section class=\"section advantage\" id=\"vorteil\" aria-labelledby=\"vorteil-titel\">\n      <div class=\"wrap split\">\n"
        . "        <h2 id=\"vorteil-titel\" class=\"title-l\">" . md($a['heading']) . "</h2>\n"
        . "        <div class=\"split-body\">\n          <p>" . md($a['text']) . "</p>\n        </div>\n      </div>\n"
        . "      <ul class=\"wrap values\">\n";
    foreach ($h['values'] as $val) {
        $out .= "        <li><strong><span>" . md($val['title']) . "</span></strong><p><span>" . md($val['text']) . "</span></p></li>\n";
    }
    $out .= "      </ul>\n    </section>\n\n";

    // Data in Switzerland
    if (!empty($h['data_section'])) {
        $d = $h['data_section'];
        $out .= "    <section class=\"section swiss-data\" id=\"daten\" aria-labelledby=\"daten-titel\">\n"
            . "      <div class=\"wrap\"><img class=\"alps\" src=\"assets/img/alpen.svg?v=" . (int) $c['settings']['asset_version'] . "\" width=\"390\" height=\"120\" alt=\"\" loading=\"lazy\"></div>\n"
            . "      <div class=\"wrap split\">\n"
            . "        <h2 id=\"daten-titel\" class=\"title-l\">" . md($d['heading']) . "</h2>\n"
            . "        <div class=\"split-body\">\n          <p>" . md($d['text']) . "</p>\n        </div>\n      </div>\n    </section>\n\n";
    }

    // Solutions
    $si = $h['solutions_image'] ?? null;
    $out .= "    <section class=\"section solutions" . ($si ? ' solutions-photo' : '') . "\" id=\"loesungen\" aria-labelledby=\"loesungen-titel\">\n";
    if ($si) {
        $sf = 'assets/img/' . e($si['file']);
        $out .= "      <div class=\"solutions-head\">\n"
            . "        <img class=\"band-media\" src=\"$sf-1376.jpg\" srcset=\"$sf-800.jpg 800w, $sf-1376.jpg 1376w\" sizes=\"100vw\" width=\"1376\" height=\"768\" alt=\"" . e($si['alt']) . "\" loading=\"lazy\">\n"
            . "        <h2 id=\"loesungen-titel\" class=\"title-l\">" . md($h['solutions_heading']) . "</h2>\n"
            . "      </div>\n      <div class=\"wrap\">\n        <ul class=\"solution-list\">\n";
    } else {
        $out .= "      <div class=\"wrap\">\n"
            . "        <h2 id=\"loesungen-titel\" class=\"title-l\">" . md($h['solutions_heading']) . "</h2>\n        <ul class=\"solution-list\">\n";
    }
    foreach ($c['solutions'] as $i => $sol) {
        $href = 'loesungen/' . e($sol['slug']) . '.html';
        $out .= "          <li>\n            <h3 class=\"title-s\"><a href=\"$href\">" . solution_heading($sol, $i) . "</a></h3>\n"
            . "            <p>" . md($sol['tile_text']) . "&nbsp;<a class=\"more\" href=\"$href\" tabindex=\"-1\" aria-hidden=\"true\">Mehr…</a></p>\n          </li>\n";
    }
    $out .= "        </ul>\n      </div>\n    </section>\n\n";

    // Method
    $m = $h['method'];
    $out .= "    <section class=\"section method\" id=\"arbeitsweise\" aria-labelledby=\"arbeitsweise-titel\">\n      <div class=\"wrap split\">\n"
        . "        <h2 id=\"arbeitsweise-titel\" class=\"title-l\">" . md($m['heading']) . "</h2>\n        <ol class=\"split-body steps\">\n";
    foreach ($m['steps'] as $st) {
        $out .= "          <li>\n            <h3 class=\"title-m\">" . md($st['title']) . "</h3>\n            <p>" . md($st['text']) . "</p>\n          </li>\n";
    }
    $out .= "        </ol>\n      </div>\n    </section>\n\n";

    $out .= str_replace('%BASE%', '', cta_band($c, $h['cta_heading'], $h['cta_text'], $h['cta_link']));
    $out .= "  </main>\n\n" . site_footer($c, '', './') . "</body>\n</html>\n";
    return $out;
}

function render_solution(array $c, array $sol): string
{
    $sp = $c['solution_page'];
    $i = (int) array_search($sol['slug'], array_column($c['solutions'], 'slug'), true);
    $path = 'loesungen/' . $sol['slug'] . '.html';
    $ld = webpage_ld($c, $path, $sol['title'] . ' | ' . $c['facts']['name'], $sol['seo_description'], $sol['modified']);
    $ld['breadcrumb'] = [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => rtrim($c['facts']['url'], '/') . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $sol['title']],
        ],
    ];
    $out = head($c, [
        'base' => '../', 'path' => $path, 'title' => $sol['title'], 'title_html' => e($sol['title'] . ' | ' . $c['facts']['name']),
        'description' => $sol['seo_description'], 'description_html' => e($sol['seo_description']),
        'og_title' => $sol['title'], 'og_description' => $sol['seo_description'], 'jsonld' => json_ld($ld),
    ]);
    $mail = e($c['facts']['email']);
    $out .= "<body>\n" . site_header($c, '../', '../') . "  <main id=\"inhalt\">\n";
    $photo = $sol['hero_image'] ?? null;
    if ($photo) {
        $f = '../assets/img/loesungen/' . e($photo['file']);
        $out .= "    <section class=\"hero hero-sub hero-photo\">\n"
            . "      <picture class=\"hero-picture\">\n"
            . "        <source media=\"(min-width: 1000px)\" srcset=\"$f-tall-1100.jpg\" width=\"1100\" height=\"1375\">\n"
            . "        <img class=\"hero-media\" src=\"$f-wide-1400.jpg\" srcset=\"$f-wide-800.jpg 800w, $f-wide-1400.jpg 1400w\" sizes=\"100vw\" width=\"1400\" height=\"875\" alt=\"" . e($photo['alt']) . "\" fetchpriority=\"high\">\n"
            . "      </picture>\n      <div class=\"wrap hero-inner\">\n        <div class=\"hero-text\">\n";
    } else {
        $out .= "    <section class=\"hero hero-sub\">\n      <div class=\"wrap hero-inner\">\n        <div class=\"hero-text\">\n";
    }
    $out .= ""
        . "          <nav class=\"crumbs\" aria-label=\"Brotkrumen\"><a href=\"../\">Startseite</a><span aria-hidden=\"true\">/</span><a href=\"../#loesungen\">Lösungen</a></nav>\n"
        . "          <h1 class=\"title-l\">" . solution_heading($sol, $i) . "</h1>\n";
    foreach (preg_split('/\n\s*\n/', trim($sol['intro'])) as $para) {
        if (trim($para) !== '') $out .= "          <p class=\"lead\">" . md($para) . "</p>\n";
    }
    $out .= "          <p class=\"buttons\"><a class=\"btn btn-primary\" href=\"#beispiele\">Beispiele ansehen</a>"
        . "<a class=\"btn btn-secondary\" href=\"" . mailto($c) . "\" data-copy=\"$mail\">Kontaktieren</a></p>\n"
        . "          <p class=\"note\" role=\"status\" aria-live=\"polite\"></p>\n"
        . "        </div>\n" . ($photo ? '' : "        <img class=\"hero-stars\" src=\"../assets/img/squiggle-stars.svg\" width=\"112\" height=\"30\" alt=\"\">\n") . "      </div>\n    </section>\n\n";

    $out .= "    <section class=\"section examples-section\" id=\"beispiele\" aria-labelledby=\"beispiele-titel\">\n      <div class=\"wrap\">\n"
        . "        <h2 id=\"beispiele-titel\" class=\"title-l\">" . md($sp['examples_heading'] ?? 'Beispiele') . "</h2>\n        <ul class=\"examples\">\n";
    foreach ($sol['examples'] as $ex) {
        $out .= "          <li class=\"example\">\n            <h3 class=\"title-s\">" . md($ex['title']) . "</h3>\n";
        if (trim($ex['text']) !== '') $out .= "            <p>" . md($ex['text']) . "</p>\n";
        $points = array_filter($ex['points'] ?? [], fn($x) => trim($x) !== '');
        if ($points) {
            $out .= "            <ul class=\"points\">\n";
            foreach ($points as $pt) $out .= "              <li>" . md($pt) . "</li>\n";
            $out .= "            </ul>\n";
        }
        $out .= "          </li>\n";
    }
    $out .= "        </ul>\n      </div>\n    </section>\n\n";

    $out .= "    <nav class=\"section other-solutions\" aria-labelledby=\"weitere-titel\">\n      <div class=\"wrap\">\n"
        . "        <h2 id=\"weitere-titel\" class=\"title-s\">" . md($sp['more_heading']) . "</h2>\n        <ul class=\"chips\">\n";
    foreach ($c['solutions'] as $o) {
        if ($o['slug'] !== $sol['slug']) {
            $out .= "          <li><a href=\"" . e($o['slug']) . ".html\">" . md(audience($o)) . "</a></li>\n";
        }
    }
    $out .= "        </ul>\n      </div>\n    </nav>\n\n";

    $out .= str_replace('%BASE%', '../', cta_band($c, 'Ihr Ablauf ist nicht dabei?', $sp['cta_text'], $sp['cta_link']));
    $out .= "  </main>\n\n" . site_footer($c, '../', '../') . "</body>\n</html>\n";
    return $out;
}

function render_imprint(array $c): string
{
    $f = $c['facts'];
    $i = $c['imprint'];
    $mail = e($f['email']);
    $maillink = "<a class=\"link\" href=\"mailto:$mail\">$mail</a>";
    $ld = webpage_ld($c, 'impressum.html', $i['seo']['title'], $i['seo']['description'], $i['modified']);
    $out = head($c, [
        'base' => '', 'path' => 'impressum.html', 'title' => $i['seo']['title'], 'title_html' => e($i['seo']['title']),
        'description' => $i['seo']['description'], 'description_html' => e($i['seo']['description']), 'jsonld' => json_ld($ld),
    ]);
    $out .= "<body>\n" . site_header($c, '', './') . "  <main id=\"inhalt\">\n";
    $out .= "    <section class=\"hero hero-sub\">\n      <div class=\"wrap\">\n        <div class=\"hero-text\">\n"
        . "          <h1 class=\"title-l\">" . md($i['h1']) . "</h1>\n        </div>\n      </div>\n    </section>\n\n";
    $out .= "    <section class=\"section doc\">\n      <div class=\"wrap doc-inner\">\n        <h2 class=\"title-s\">Impressum</h2>\n";
    $out .= "        <p>" . e($f['name']) . "<br>" . e($f['owner_role']) . ": " . e($f['owner']) . "<br>" . e($f['street']) . "<br>"
        . e($f['postal_code'] . ' ' . $f['city']) . "<br>" . e($f['country_name']) . "</p>\n";
    $out .= "        <p>Telefon <a class=\"link\" href=\"tel:" . phone_href($f['phone']) . "\">" . phone_html($f['phone']) . "</a><br>E-Mail <a class=\"link\" href=\"mailto:$mail\" data-copy=\"$mail\">$mail</a></p>\n";
    $out .= "        <p class=\"note\" role=\"status\" aria-live=\"polite\"></p>\n";
    foreach ($i['sections'] as $sec) {
        $out .= "\n        <h2 class=\"title-s\">" . md($sec['heading']) . "</h2>\n";
        foreach (preg_split('/\n\s*\n/', trim($sec['text'])) as $para) {
            $out .= "        <p>" . str_replace('[E-Mail]', $maillink, md($para)) . "</p>\n";
        }
    }
    $out .= "\n        <p class=\"stand\">" . md($i['stand']) . "</p>\n      </div>\n    </section>\n  </main>\n\n";
    $out .= site_footer($c, '', './') . "</body>\n</html>\n";
    return $out;
}

function render_404(array $c): string
{
    $n = $c['notfound'];
    // Root-absolute paths: this page is served for any missing URL on luminelli.ch
    $out = head($c, [
        'base' => '/', 'path' => '', 'title' => $n['title'], 'title_html' => e($n['title']), 'robots' => 'noindex',
    ]);
    $out .= "<body>\n" . site_header($c, '/', '/') . "  <main id=\"inhalt\">\n"
        . "    <section class=\"hero hero-sub hero-404\">\n      <div class=\"wrap\">\n        <div class=\"hero-text\">\n"
        . "          <p class=\"eyebrow\">Fehler 404</p>\n"
        . "          <h1 class=\"title-l\">" . md($n['h1']) . "</h1>\n"
        . "          <p class=\"lead\">" . md($n['text']) . "</p>\n"
        . "          <p class=\"buttons\"><a class=\"btn btn-primary\" href=\"/\">" . md($n['link']) . "</a></p>\n"
        . "        </div>\n      </div>\n    </section>\n  </main>\n\n"
        . site_footer($c, '/', '/') . "</body>\n</html>\n";
    return $out;
}

function render_sitemap(array $c): string
{
    $site = rtrim($c['facts']['url'], '/');
    $rows = [["$site/", $c['home']['modified']], ["$site/impressum.html", $c['imprint']['modified']]];
    foreach ($c['solutions'] as $s) {
        $rows[] = ["$site/loesungen/{$s['slug']}.html", $s['modified']];
    }
    $out = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($rows as [$loc, $mod]) {
        $out .= "  <url><loc>" . e($loc) . "</loc><lastmod>" . e($mod) . "</lastmod></url>\n";
    }
    return $out . "</urlset>\n";
}

function render_llms(array $c): string
{
    $f = $c['facts'];
    $l = $c['llms'];
    $site = rtrim($f['url'], '/');
    $out = "# {$f['name']}\n\n> " . plain($l['summary']) . "\n\nWebsite: $site/\nSprache: Deutsch (Schweiz)\nStand: {$l['stand']}\n\n## Angebot\n\n";
    foreach (lines($l['offer']) as $line) $out .= '- ' . plain($line) . "\n";
    $out .= "\n## Zielgruppe\n\n" . plain($l['audience']) . "\n\n## Lösungen\n\n";
    foreach ($c['solutions'] as $s) {
        $out .= "- [" . plain($s['title']) . "]($site/loesungen/{$s['slug']}.html): " . plain($s['tile_text']) . "\n";
        foreach ($s['examples'] as $ex) $out .= "  - " . plain($ex['title']) . ': ' . plain($ex['text']) . "\n";
    }
    $out .= "\n## Kontakt\n\n- {$f['name']}, {$f['owner']}, {$f['street']}, {$f['postal_code']} {$f['city']}, {$f['country_name']}\n"
        . "- Telefon: {$f['phone']}\n- E-Mail: {$f['email']}\n- " . plain($l['contact_note']) . "\n\n## Seiten\n\n"
        . "- [Startseite]($site/): Angebot und Kontakt\n";
    foreach ($c['solutions'] as $s) $out .= "- [" . plain($s['title']) . "]($site/loesungen/{$s['slug']}.html)\n";
    return $out . "- [Impressum und Datenschutz]($site/impressum.html)\n";
}

/** Write every static file. Returns the list of written paths (relative to the site root). */
function build(array $c): array
{
    $files = [
        'index.html' => render_home($c),
        'impressum.html' => render_imprint($c),
        '404.html' => render_404($c),
        'sitemap.xml' => render_sitemap($c),
        'llms.txt' => render_llms($c),
    ];
    foreach ($c['solutions'] as $s) {
        $files['loesungen/' . $s['slug'] . '.html'] = render_solution($c, $s);
    }
    if (!is_dir(ROOT . '/loesungen')) mkdir(ROOT . '/loesungen');
    // remove pages of deleted solutions
    foreach (glob(ROOT . '/loesungen/*.html') as $old) {
        if (!isset($files['loesungen/' . basename($old)])) unlink($old);
    }
    foreach ($files as $path => $html) {
        file_put_contents(ROOT . '/' . $path, $html, LOCK_EX);
    }
    return array_keys($files);
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    foreach (build(load_content()) as $p) echo "$p\n";
}
