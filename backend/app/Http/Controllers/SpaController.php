<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Models\ToolPreset;
use App\Models\Wheel;
use App\Services\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Serves the built React app (public/spa/index.html) for every non-API URL and
 * injects SEO meta tags + white-label settings so the first paint is branded
 * and crawlers see per-page titles (shared wheels, picker tools, CMS pages).
 */
class SpaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $indexFile = public_path(trim(config('pickerplay.spa_path', 'spa'), '/').'/index.html');
        if (! is_file($indexFile)) {
            return response('<h1>Frontend not built</h1><p>Run <code>npm run build</code> inside /frontend (it outputs to backend/public/spa).</p>', 503);
        }

        $boot = SiteSettings::bootstrap();
        $s = $boot['settings'];
        $site = $s['site_name'] ?? 'PickerPlay';
        $base = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');
        $path = trim($request->path(), '/');

        $meta = [
            'title' => $s['meta_title'] ?: $site,
            'description' => $s['meta_description'] ?? '',
            'image' => $this->abs($s['og_image'] ?? '', $base),
            'robots' => 'index,follow',
            'canonical' => $base.($path === '' ? '/' : '/'.$path),
        ];
        $status = 200;
        $preload = null;
        $ssr = null; // [h1, html] – readable content for crawlers before React loads

        if (preg_match('#^page/([a-z0-9_-]+)$#i', $path, $m)) {
            $page = Page::where('slug', $m[1])->where('is_published', true)->first();
            if ($page) {
                $meta['title'] = "{$page->title} | {$site}";
                $meta['description'] = $page->meta_description ?: Str::limit(strip_tags((string) $page->content), 155);
                $ssr = [$page->title, (string) $page->content];
            } else {
                $status = 404;
            }
        } elseif (preg_match('#^(embed/)?([a-z0-9]{3}-[a-z0-9]{3})$#i', $path, $m)) {
            $wheel = Wheel::where('kind', 'shared')->where('share_code', strtolower($m[2]))->first();
            if ($wheel) {
                $names = collect($wheel->config['entries'] ?? [])->pluck('text')->filter()->take(8)->implode(', ');
                $title = $wheel->title ?: 'Shared wheel';
                $meta['title'] = "{$title} | {$site}";
                $meta['description'] = $wheel->visibility === 'link_spin'
                    ? "Spin the {$title} wheel on {$site}."
                    : Str::limit("Spin the wheel: {$names}", 155);
                $meta['robots'] = ($wheel->visibility === 'public' && ! $m[1]) ? 'index,follow' : 'noindex,follow';
            } else {
                $status = 404;
            }
        } elseif ($path === 'blog') {
            $meta['title'] = "Blog – Tips, Ideas & Guides | {$site}";
            $meta['description'] = "Ideas, guides and tips for using random pickers, spinning wheels and team generators in class, at work, at parties and on stream.";
            $list = Post::live()->orderByDesc('published_at')->limit(50)->get(['slug', 'title', 'excerpt']);
            $ssr = ['Blog', '<p>'.e($meta['description']).'</p>'.$list->map(fn ($p) => '<h2><a href="/blog/'.e($p->slug).'">'.e($p->title).'</a></h2>'.($p->excerpt ? '<p>'.e($p->excerpt).'</p>' : ''))->implode('')];
        } elseif (preg_match('#^blog/([a-z0-9_-]+)$#i', $path, $m)) {
            $post = Post::live()->where('slug', $m[1])->first();
            if ($post) {
                $meta['title'] = ($post->meta_title ?: $post->title)." | {$site}";
                $meta['description'] = $post->meta_description ?: ($post->excerpt ?: Str::limit(strip_tags((string) $post->content), 155));
                $ssr = [$post->title, (string) $post->content];
                if ($post->cover_image) {
                    $meta['image'] = $this->abs($post->cover_image, $base);
                }
            } else {
                $status = 404;
                $meta['robots'] = 'noindex';
            }
        } elseif ($path === 'contact') {
            $meta['title'] = "Contact Us | {$site}";
            $meta['description'] = "Questions, ideas or business enquiries? Contact the {$site} team by form or email – we usually reply within 2 business days.";
            $mail = $s['contact_email'] ?? 'support@pickerplay.com';
            $ssr = ['Contact Us', '<p>'.e($meta['description']).'</p><p>Email: <a href="mailto:'.e($mail).'">'.e($mail).'</a></p>'];
        } elseif ($path === 'polling-wheel') {
            $meta['title'] = "Polling Wheel – Create a Free Online Poll & Vote | {$site}";
            $meta['description'] = 'Create a quick poll with Yes, No, Maybe or your own answers, share the link and watch the votes fill a live results wheel. Free for teams, classes and groups.';
            $ssr = ['Polling Wheel – Create a Free Online Poll', '<p>'.e($meta['description']).'</p>'];
        } elseif (preg_match('#^poll/([a-z0-9]{7})(/results)?$#i', $path, $m)) {
            $poll = \App\Models\Poll::where('code', strtolower($m[1]))->first();
            $meta['robots'] = 'noindex,nofollow';
            if ($poll) {
                $meta['title'] = "Vote: {$poll->question} | {$site}";
                $meta['description'] = 'Cast your vote: '.Str::limit(collect($poll->options)->pluck('text')->implode(' · '), 140);
            } else {
                $status = 404;
            }
        } elseif ($path === 'team-picker') {
            $tpTitle = trim((string) ($s['tp_meta_title'] ?? '')) ?: 'Team Picker – Random Team Generator | {site}';
            $meta['title'] = str_replace('{site}', $site, $tpTitle);
            $meta['description'] = trim((string) ($s['tp_meta_description'] ?? '')) ?: 'Split names into random, fair teams or groups in one click. Pick team leaders, balance by gender or skill, copy or download the result. Free.';
            $ssr = [trim((string) ($s['tp_heading'] ?? '')) ?: 'Team Picker', '<p>'.e($s['tp_subheading'] ?? '').'</p><p>'.e($meta['description']).'</p>'];
        } elseif ($path !== '' && preg_match('#^[a-z0-9_-]+$#i', $path)
            && ! in_array($path, ['gallery', 'account', 'admin', 'reset-password'], true)) {
            $tool = ToolPreset::where('slug', $path)->where('is_active', true)->first();
            if ($tool) {
                $meta['title'] = $tool->meta_title ?: "{$tool->name} | {$site}";
                $meta['description'] = $tool->meta_description ?: $meta['description'];
                $preload = ['tool' => $tool->only(['slug', 'name', 'heading', 'meta_title', 'meta_description', 'config', 'content', 'emoji'])];
                $ssr = [$tool->heading ?: $tool->name, (string) $tool->content];
            } else {
                $status = 404;
                $meta['robots'] = 'noindex';
            }
        } elseif (str_starts_with($path, 'admin') || str_starts_with($path, 'account') || str_starts_with($path, 'reset-password')) {
            $meta['robots'] = 'noindex,nofollow';
        } elseif ($path === 'gallery') {
            $meta['title'] = "Wheel Gallery | {$site}";
        }
        if ($path === '') {
            $ssr = ['Random Name Picker Wheel – Spin to Pick a Winner', $this->homeContent($meta['description'])];
        }

        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $favicon = $s['favicon_url'] ?? '';
        $head = implode("\n    ", array_filter([
            '<meta name="description" content="'.$e($meta['description']).'">',
            '<meta name="robots" content="'.$e($meta['robots']).'">',
            '<link rel="canonical" href="'.$e($meta['canonical']).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.$e($site).'">',
            '<meta property="og:title" content="'.$e($meta['title']).'">',
            '<meta property="og:description" content="'.$e($meta['description']).'">',
            '<meta property="og:url" content="'.$e($meta['canonical']).'">',
            $meta['image'] ? '<meta property="og:image" content="'.$e($meta['image']).'">' : null,
            $meta['image'] && str_ends_with($meta['image'], '/brand/og-image.jpg') ? '<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">' : null,
            $meta['image'] ? '<meta property="og:image:alt" content="'.$e($site.' – spin the wheel to pick a random winner').'">' : null,
            '<meta name="twitter:card" content="summary_large_image">',
            '<meta name="twitter:title" content="'.$e($meta['title']).'">',
            '<meta name="twitter:description" content="'.$e($meta['description']).'">',
            $meta['image'] ? '<meta name="twitter:image" content="'.$e($meta['image']).'">' : null,
            '<meta name="theme-color" content="'.$e($s['primary_color'] ?? '#5546c9').'">',
            $favicon ? '<link rel="icon" href="'.$e($favicon).'">' : null,
            $favicon ? '<link rel="apple-touch-icon" href="'.$e($favicon).'">' : null,
            '<script>window.__PP_BOOT__='.json_encode($boot + ['preload' => $preload], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE).';</script>',
            $this->structuredData($s, $path, $base, $site, $meta, $ssr[1] ?? ''),
            $this->consentDefaults($s, $path),
            ! empty($s['google_analytics_id']) ? $this->analytics($s['google_analytics_id']) : null,
            ! empty($s['custom_css']) ? '<style id="pp-custom-css">'.str_ireplace('</style', '', $s['custom_css']).'</style>' : null,
            $s['custom_head_html'] ?? null,
            $this->adsense($s, $path),
        ]));

        $html = file_get_contents($indexFile);
        $html = preg_replace('#<title>.*?</title>#s', '<title>'.$e($meta['title']).'</title>', $html, 1);
        $html = preg_replace('#<link rel="icon"[^>]*>#', '', $html);
        $html = str_replace('</head>', "    {$head}\n  </head>", $html);
        if ($ssr && $status === 200) {
            $html = str_replace('<div id="root"></div>', '<div id="root">'.$this->ssrBody($ssr[0], $ssr[1], $site).'</div>', $html);
        }
        $html = str_replace('<html lang="en">', '<html lang="'.$e(app()->getLocale()).'">', $html);

        $response = response($html, $status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-cache, private');
        // Only /embed/{code} may be framed by other sites (OBS, LMS, client websites)
        if (! str_starts_with($path, 'embed/')) {
            $response->header('X-Frame-Options', 'SAMEORIGIN');
        }

        return $response;
    }

    private function abs(string $url, string $base): string
    {
        if ($url === '') {
            return '';
        }

        return preg_match('#^https?://#', $url) ? $url : $base.'/'.ltrim($url, '/');
    }

    private function analytics(string $id): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', $id);

        return "<script async src=\"https://www.googletagmanager.com/gtag/js?id={$id}\"></script>"
            ."<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{$id}');</script>";
    }

    /** AdSense loader (enables Auto ads + manual units). Never on admin/account pages or on embeds framed by other sites. */
    private function adsense(array $s, string $path): ?string
    {
        $pub = SiteSettings::adsensePub();
        if (! $pub || ($s['ads_enabled'] ?? '0') !== '1') {
            return null;
        }
        if (preg_match('#^(admin|account|reset-password|embed/)#', $path)) {
            return null;
        }
        $client = 'ca-'.$pub;

        return '<meta name="google-adsense-account" content="'.$client.'">'."\n    "
            .'<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client='.$client.'" crossorigin="anonymous"></script>';
    }

    /**
     * Google Consent Mode v2 defaults – must run before Analytics / AdSense.
     * Until the visitor presses "Accept all" in the cookie box, Google tags run cookieless.
     */
    private function consentDefaults(array $s, string $path): ?string
    {
        if (($s['cookie_enabled'] ?? '0') !== '1' || ($s['cookie_consent_mode'] ?? '0') !== '1' || str_starts_with($path, 'admin')) {
            return null;
        }

        return "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}"
            ."(function(){var c=null;try{c=JSON.parse(localStorage.getItem('pp.cookieConsent')||'null')}catch(e){}"
            ."var g=c&&c.choice==='all'?'granted':'denied';"
            ."gtag('consent','default',{ad_storage:g,analytics_storage:g,ad_user_data:g,ad_personalization:g,functionality_storage:'granted',security_storage:'granted',wait_for_update:500});"
            ."gtag('set','ads_data_redaction',g==='denied');})();</script>";
    }

    /**
     * schema.org JSON-LD: tells Google that "PickerPlay" is a distinct brand / web app
     * (home page: Organization + WebSite + WebApplication; tool pages: WebApplication).
     */
    private function structuredData(array $s, string $path, string $base, string $site, array $meta, string $content = ''): ?string
    {
        if (str_starts_with($path, 'admin') || str_starts_with($path, 'account') || str_starts_with($path, 'embed/')) {
            return null;
        }
        $logo = $this->abs($s['logo_url'] ?? '', $base);
        $org = array_filter([
            '@type' => 'Organization',
            '@id' => $base.'/#organization',
            'name' => $site,
            'url' => $base.'/',
            'logo' => $logo ?: null,
            'email' => $s['contact_email'] ?? null,
        ]);
        $app = [
            '@type' => 'WebApplication',
            'name' => $path === '' ? $site.' Wheel Spinner' : preg_replace('/\s*\|.*$/', '', $meta['title']),
            'url' => $meta['canonical'],
            'description' => $meta['description'],
            'applicationCategory' => 'UtilitiesApplication',
            'operatingSystem' => 'Any (web browser)',
            'isAccessibleForFree' => true,
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
            'publisher' => ['@id' => $base.'/#organization'],
        ];
        $graph = [$org];
        if ($path === '') {
            $graph[] = ['@type' => 'WebSite', '@id' => $base.'/#website', 'name' => $site, 'alternateName' => array_values(array_unique([preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $site), parse_url($base, PHP_URL_HOST)])), 'url' => $base.'/', 'publisher' => ['@id' => $base.'/#organization']];
            $graph[] = $app;
        } elseif (! preg_match('#^(page|blog|poll)/|^(blog|gallery|contact)$#', $path) && $meta['robots'] === 'index,follow') {
            $graph[] = $app;
        }

        if ($path !== '' && $meta['robots'] === 'index,follow') {
            $crumbs = [['Home', $base.'/']];
            if (str_starts_with($path, 'blog/')) {
                $crumbs[] = ['Blog', $base.'/blog'];
            }
            $crumbs[] = [trim(preg_replace('/\s*\|.*$/', '', $meta['title'])), $meta['canonical']];
            $graph[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs)),
            ];
        }
        if ($faq = $this->faqSchema($content, $meta['canonical'])) {
            $graph[] = $faq;
        }

        return '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).'</script>';
    }

    /**
     * Plain HTML version of the page inside <div id="root">. Visitors see it only for a moment
     * (React replaces it on load), but crawlers that don't run JavaScript – and slow connections –
     * get the real heading, text and links instead of an empty page.
     */
    private function ssrBody(string $h1, string $html, string $site): string
    {
        $html = preg_replace('#<(script|style|iframe)\b[^>]*>.*?</\1>#is', '', $html);
        $links = \Illuminate\Support\Facades\Cache::remember('pp.ssr.links', 600, function () {
            $tools = ToolPreset::where('is_active', true)->get(['slug', 'name'])
                ->map(fn ($t) => '<a href="/'.e($t->slug).'">'.e($t->name).'</a>');
            $pages = Page::where('is_published', true)->get(['slug', 'title'])
                ->reject(fn ($p) => $p->slug === 'blog') // the blog lives at /blog, linked separately
                ->map(fn ($p) => '<a href="/page/'.e($p->slug).'">'.e($p->title).'</a>');

            return '<nav aria-label="Tools"><a href="/">Name Picker Wheel</a> · <a href="/team-picker">Team Picker</a> · <a href="/polling-wheel">Polling Wheel</a> · '
                .$tools->implode(' · ').'</nav>'
                .'<footer><a href="/blog">Blog</a> · <a href="/contact">Contact us</a> · '.$pages->implode(' · ').'</footer>';
        });
        [$nav, $footer] = explode('<footer>', $links, 2);

        return '<div class="pp-ssr" style="max-width:860px;margin:0 auto;padding:16px;line-height:1.6;font-family:system-ui,sans-serif">'
            .'<header><a href="/"><strong>'.e($site).'</strong></a></header>'.$nav
            .'<main><h1>'.e($h1).'</h1>'.$html.'</main><footer>'.$footer.'</div>';
    }

    /**
     * FAQPage structured data from the page's own FAQ – tool pages use <details><summary>Q</summary>A</details>,
     * blog posts use <h3>Q</h3><p>A</p> under a "Frequently asked questions" heading. Only questions that are
     * visible on the page are included (Google's rule for FAQ markup).
     */
    private function faqSchema(string $html, string $url): ?array
    {
        if ($html === '') {
            return null;
        }
        $clean = fn ($t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $pairs = [];
        if (preg_match_all('#<details[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $pairs[] = [$clean($x[1]), $clean($x[2])];
            }
        }
        if (! $pairs && preg_match('#<h2[^>]*>\s*(?:Frequently asked questions|FAQs?)\s*</h2>(.*?)(?=<h2|$)#is', $html, $sec)
            && preg_match_all('#<h3[^>]*>(.*?)</h3>\s*((?:<p[^>]*>.*?</p>\s*)+)#is', $sec[1], $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $pairs[] = [$clean($x[1]), $clean($x[2])];
            }
        }
        $pairs = array_values(array_filter($pairs, fn ($p) => $p[0] !== '' && $p[1] !== ''));
        if (! $pairs) {
            return null;
        }

        return [
            '@type' => 'FAQPage',
            '@id' => $url.'#faq',
            'mainEntity' => array_map(fn ($p) => [
                '@type' => 'Question',
                'name' => $p[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $p[1]],
            ], array_slice($pairs, 0, 10)),
        ];
    }

    /**
     * Readable home page text for crawlers – the same sections the React page shows under the wheel
     * (InfoCards.jsx), so search engines see real content, not only the canvas.
     */
    private function homeContent(string $intro): string
    {
        return '<p>'.e($intro).'</p>'
            .'<h2>What is the wheel spinner for?</h2><p>People find new uses for the wheel every day. A few favourites:</p><ul>'
            .'<li>Teachers: pick which student answers next, form groups or choose the next topic.</li>'
            .'<li>Shops and brands: draw the winner of a giveaway or a lucky-customer prize live.</li>'
            .'<li>Events and webinars: choose a lucky winner among attendees.</li>'
            .'<li>Teams at work: decide who speaks first in stand-up or who presents next.</li>'
            .'<li>Parties and game nights: decide who goes first, truth or dare, or the next challenge.</li></ul>'
            .'<h2>Wheel features</h2><ul>'
            .'<li><strong>Weighted entries:</strong> make some slices bigger and more likely in Advanced mode.</li>'
            .'<li><strong>Multiple wheels:</strong> run several wheels side by side and spin them together.</li>'
            .'<li><strong>Images:</strong> add pictures to entries, the centre of the wheel or the background.</li>'
            .'<li><strong>Sounds and confetti:</strong> ticking, drum roll, applause, fanfare and more.</li>'
            .'<li><strong>Share links:</strong> create a short link anyone can open and spin.</li>'
            .'<li><strong>Team picker:</strong> split names into random teams or groups with the <a href="/team-picker">Team Picker</a>.</li>'
            .'<li><strong>API and embedding:</strong> put a wheel on your own site or stream.</li></ul>'
            .'<h2>How to use the wheel spinner</h2><p>Type your entries in the box next to the wheel, one per line. Click the wheel to spin and get a random winner. Use Customize at the top of the page to change colours, sounds and spin time.</p>'
            .'<h2>Frequently asked questions</h2>'
            .'<h3>How does the wheel pick a result?</h3><p>Every result comes from your browser’s built-in secure random number generator (the Web Crypto API). Each entry’s chance matches its share of the wheel, so equal entries have equal chances.</p>'
            .'<h3>Why did the same name win twice?</h3><p>Each spin is independent, like flipping a coin, so the same result can come up again. To avoid repeats, remove the winner after each spin.</p>'
            .'<h3>Can I use the wheel in OBS or Streamlabs?</h3><p>Yes. Share your wheel, then add its stream link as a browser source in your streaming software.</p>'
            .'<h3>Is my data private?</h3><p>The wheel you are editing stays in your browser. Nothing is uploaded unless you save it to your account or create a share link.</p>';
    }
}
