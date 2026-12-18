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
                $t = trim($post->meta_title ?: $post->title);
                $meta['title'] = stripos($t, $site) !== false ? $t : "{$t} | {$site}"; // no "| PickerPlay | PickerPlay"
                $meta['description'] = $post->meta_description ?: ($post->excerpt ?: Str::limit(strip_tags((string) $post->content), 155));
                $pub = $post->published_at ?: $post->created_at;
                $mod = $post->updated_at && $pub && $post->updated_at->gt($pub) ? $post->updated_at : $pub;
                $meta['article'] = ['headline' => $post->title, 'published' => $pub?->toAtomString(), 'modified' => $mod?->toAtomString()];
                $dates = $pub ? '<p><time datetime="'.e($pub->toAtomString()).'">Published '.e($pub->format('j M Y')).'</time>'
                    .($mod && $mod->ne($pub) && $mod->diffInDays($pub, true) >= 1 ? ' · <time datetime="'.e($mod->toAtomString()).'">Updated '.e($mod->format('j M Y')).'</time>' : '').'</p>' : '';
                $ssr = [$post->title, $dates.(string) $post->content];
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
            $ssr = ['Polling Wheel – Create a Free Online Poll', $this->pollContent()];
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
            $ssr = [trim((string) ($s['tp_heading'] ?? '')) ?: 'Team Picker', '<p>'.e($s['tp_subheading'] ?? '').'</p>'
                .(($s['tp_show_guide'] ?? '1') !== '0' ? $this->teamContent() : '<p>'.e($meta['description']).'</p>')];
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
            '<meta property="og:type" content="'.(isset($meta['article']) ? 'article' : 'website').'">',
            ! empty($meta['article']['published']) ? '<meta property="article:published_time" content="'.$e($meta['article']['published']).'">' : null,
            ! empty($meta['article']['modified']) ? '<meta property="article:modified_time" content="'.$e($meta['article']['modified']).'">' : null,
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
            // Pages must never be cached by a CDN: a stale page points at old CSS/JS files
            // that no longer exist after a deploy, which shows the unstyled text version.
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0, private')
            ->header('CDN-Cache-Control', 'no-store');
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
        // A plain WebPage: Google only accepts SoftwareApplication/WebApplication markup with real
        // ratings or reviews (aggregateRating / review), and we never publish made-up ratings.
        $app = [
            '@type' => 'WebPage',
            '@id' => $meta['canonical'].'#webpage',
            'name' => $path === '' ? $site.' Wheel Spinner' : preg_replace('/\s*\|.*$/', '', $meta['title']),
            'url' => $meta['canonical'],
            'description' => $meta['description'],
            'isAccessibleForFree' => true,
            'isPartOf' => ['@id' => $base.'/#website'],
            'publisher' => ['@id' => $base.'/#organization'],
        ];
        $graph = [$org];
        $graph[] = ['@type' => 'WebSite', '@id' => $base.'/#website', 'name' => $site, 'alternateName' => array_values(array_unique([preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $site), parse_url($base, PHP_URL_HOST)])), 'url' => $base.'/', 'publisher' => ['@id' => $base.'/#organization']];
        if ($path === '') {
            $graph[] = $app;
        } elseif (! preg_match('#^(page|blog|poll)/|^(blog|gallery|contact)$#', $path) && $meta['robots'] === 'index,follow') {
            $graph[] = $app;
        }

        if (! empty($meta['article']['published'])) {
            $graph[] = array_filter([
                '@type' => 'BlogPosting',
                '@id' => $meta['canonical'].'#article',
                'headline' => $meta['article']['headline'],
                'description' => $meta['description'],
                'url' => $meta['canonical'],
                'mainEntityOfPage' => $meta['canonical'],
                'image' => $meta['image'] ?: null,
                'datePublished' => $meta['article']['published'],
                'dateModified' => $meta['article']['modified'],
                'author' => ['@id' => $base.'/#organization'],
                'publisher' => ['@id' => $base.'/#organization'],
            ]);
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
            .'<h2>Ready-made wheels for every decision</h2><p>Not every choice is about names. Open a wheel that is already set up and spin in one click:</p><ul>'
            .'<li><a href="/yes-no-wheel">Yes or No Wheel</a> – a quick answer when you are stuck on a simple choice.</li>'
            .'<li><a href="/number-picker">Random Number Generator</a> – raffle tickets, seat numbers and maths games.</li>'
            .'<li><a href="/team-picker">Team Picker</a> – split a list of names into fair random teams or groups.</li>'
            .'<li><a href="/polling-wheel">Polling Wheel</a> – let a group vote from their phones and watch the results live.</li>'
            .'<li><a href="/truth-or-dare-wheel">Truth or Dare Wheel</a> – family-friendly questions and dares for parties.</li>'
            .'<li><a href="/what-to-eat-wheel">What Should I Eat Wheel</a> – end the daily “what’s for dinner?” debate.</li></ul>'
            .'<h2>Random name picker for classrooms</h2><p>Teachers use the wheel to choose who answers next, so every student has an equal chance and stays ready. Paste your class list once, save the wheel, and press Remove after each pick until everyone has had a turn. You can also assign weekly classroom jobs, choose presentation order or split the class into groups with the Team Picker. First names or initials are enough – the list stays in your browser unless you save or share it.</p><p><a href="/blog/random-name-picker-for-teachers">20 classroom ideas</a></p>'
            .'<h2>Tips for a fair giveaway or raffle</h2><ol><li>Clean the list first: remove duplicates and entries that broke your rules.</li><li>Show the full list on screen before you spin.</li><li>Spin live – on a stream, a video call or a screen recording.</li><li>Press Remove after each winner if one person can only win once.</li><li>Share the wheel link so everyone can see which entries were included.</li></ol><p><a href="/blog/random-giveaway-winner-picker">Giveaway guide</a></p>'
            .'<h2>Why spin a wheel instead of drawing from a hat?</h2><p>A hat needs paper slips, can lose names and happens out of sight. An online wheel is faster and easier to trust: everyone sees every entry, the spin happens on screen, and the result is chosen by a secure random generator rather than by a hand that might peek. You can also run the same draw again next week in one click, remove winners automatically and keep a record of every result.</p>'
            .'<h2>10 ideas to try today</h2><ol><li>Choose who answers the next question in class.</li><li>Pick the winner of a comment giveaway.</li><li>Decide the order of presentations or stand-up speakers.</li><li>Assign weekly chores at home or in a shared flat.</li><li>Pick tonight’s film or dinner.</li><li>Choose a challenge for a game night or live stream.</li><li>Draw Secret Santa pairs for the office.</li><li>Pick a random country or state for a geography quiz.</li><li>Choose a workout or a dance move for a fitness break.</li><li>Settle a tie with a quick yes or no.</li></ol>'
            .'<h2>Add names in seconds</h2><p>Copy a column from Excel or Google Sheets and paste it straight into the entries box – each line becomes a slice. Large lists can be imported directly from a Google Sheet. When the wheel is ready, save it to your free account, download it as a file, or create a share link so others can open the same wheel.</p>'
            .'<h2>Make the wheel your own</h2><p>Open Customize to change the colours, add a background or centre image, pick a sound and set how long the wheel spins. Add a title for your audience, switch to dark mode for streams, or go fullscreen on a projector. Need two decisions at once? Add a second wheel – for example names and tasks – and spin both together.</p>'
            .'<h2>Frequently asked questions</h2>'
            .'<h3>How does the wheel pick a result?</h3><p>Every result comes from your browser’s built-in secure random number generator (the Web Crypto API). Each entry’s chance matches its share of the wheel, so equal entries have equal chances.</p>'
            .'<h3>Why did the same name win twice?</h3><p>Each spin is independent, like flipping a coin, so the same result can come up again. To avoid repeats, remove the winner after each spin.</p>'
            .'<h3>Can I use the wheel in OBS or Streamlabs?</h3><p>Yes. Share your wheel, then add its stream link as a browser source in your streaming software.</p>'
            .'<h3>Is it free?</h3><p>Yes. Every feature of the wheel is free to use.</p>'
            .'<h3>Do I need an account?</h3><p>No. You only need a free account to save wheels and open them on another device.</p>'
            .'<h3>Does it work on phones?</h3><p>Yes. It works in any modern browser on phones, tablets, laptops and smart TVs, with nothing to install.</p>'
            .'<h3>How many entries can I add?</h3><p>As many as you need – hundreds or even thousands. Every entry keeps an equal chance, even when there are too many to show every name on the wheel.</p>'
            .'<h3>Can the winner be removed automatically?</h3><p>Yes. In Customize, turn on automatic removal and each winner leaves the wheel after the spin.</p>'
            .'<h3>Can I put the wheel on my website?</h3><p>Yes. Use Share to get embed code for your site or a stream link for OBS and Streamlabs.</p>'
            .'<h3>Is my data private?</h3><p>The wheel you are editing stays in your browser. Nothing is uploaded unless you save it to your account or create a share link.</p>';
    }

    /** Team Picker guide text for crawlers – the same text TeamPicker.jsx (TeamContent) shows below the tool. */
    private function teamContent(): string
    {
        return <<<'HTML'
<p>Tired of “that’s not fair!” and 10 minutes wasted picking teams?</p> <p>Paste your list of names and split it into fair, random teams in one click. No sign-up, no install, completely free. Also known as a random group generator, team randomizer or team picker wheel, it is a quick way to make fair random teams for games, classrooms, work projects and events.</p> <h2>How to split a list of names into teams</h2> <ol> <li>Paste or type your names in the box, one per line.</li> <li>Choose the number of teams, or switch to “Members per team”.</li> <li>Tick “Pick a team leader” if each group needs a captain.</li> <li>Press Start generating and watch the names drop into the teams.</li> <li>Copy the result or download it as CSV.</li> </ol> <p>Every name is shuffled with a secure random generator, so nobody can game the draw.</p> <h2>Pick a team leader</h2> <p>Turn on “Pick a team leader” and the tool randomly chooses a leader, captain or spokesperson for every group as soon as the teams are made. The leader is marked with a 👑 and listed first.</p> <h2>Team Picker is best for</h2> <ul> <li><b>Teachers:</b> classroom groups, presenters and line leaders</li> <li><b>Coaches:</b> fair sides for practice and a random captain</li> <li><b>Offices:</b> team-building, hackathons and project squads</li> <li><b>Workshops:</b> breakout rooms and a spokesperson per table</li> <li><b>Games &amp; parties:</b> quiz teams, pairs and who goes first</li> <li><b>Tournaments:</b> random draws for brackets and pools</li> </ul> <h2>Balance teams fairly</h2> <p>Want an even mix of boys and girls, or beginners and experts? Add a label after a comma and tick “Balance teams by label”.</p> <pre>Amelia, girl Tom, boy Nissy, girl Satvik, boy</pre> <p>Each label is spread evenly across all teams, and team sizes never differ by more than one person.</p> <h2>How many teams should I make?</h2> <p>A quick guide for common group sizes:</p> <ul> <li>10 people: 2 teams of 5, or 5 pairs</li> <li>12 people: 3 teams of 4, or 4 teams of 3</li> <li>20 people: 4 teams of 5, or 5 teams of 4</li> <li>24 people: 4 teams of 6, 6 teams of 4, or 8 teams of 3</li> <li>30 people: 5 teams of 6, 6 teams of 5, or 10 teams of 3</li> </ul> <p>If the numbers don’t divide evenly, some teams get one extra person – for example 25 people in 4 teams become 7, 6, 6 and 6.</p> <h2>Random teams vs captains picking players</h2> <p>When captains take turns choosing, the same people are always picked last, friends stick together and it takes ages. Random teams are quicker and kinder: nobody is left standing at the end, groups mix people who don’t usually work together, and the result is easy to accept because nobody chose it. If you still want captains, let the tool pick a random leader for each team.</p> <h2>Ideas for classrooms</h2> <ul> <li>Project groups that change every term so students meet new classmates.</li> <li>Reading or lab partners with “Members per team” set to 2.</li> <li>Quiz teams for review games, balanced by a label such as reading level.</li> <li>A random spokesperson for each group to report back to the class.</li> </ul> <h2>Ideas for work and events</h2> <ul> <li>Breakout rooms for workshops and online meetings.</li> <li>Hackathon and project squads that mix departments.</li> <li>Table groups for conferences, training days and team-building.</li> <li>Lunch-buddy or coffee pairings to help new starters meet people.</li> </ul> <h2>Tips for sports and games</h2> <p>For football, cricket, basketball or quiz nights, add a skill label after each name – for example “Arjun, A” for strong players and “Meera, B” for newer ones – and tick “Balance teams by label”. Each team gets a similar mix. Shuffle again between rounds to keep games fresh, and let the tool pick a captain for each side.</p> <h2>Fun team name ideas</h2> <p>Tick “Custom team names” and paste a few of these, one per line:</p> <ul> <li>Colours: Red Rockets, Blue Comets, Green Giants, Golden Eagles</li> <li>Animals: Tigers, Falcons, Dolphins, Pandas, Wolves</li> <li>Space: Astronauts, Shooting Stars, Galaxy Gang, Moonwalkers</li> <li>Office: Deadline Dodgers, Coffee Crew, Spreadsheet Stars</li> <li>Quiz night: Quizzly Bears, Know-It-Owls, The Brainstormers</li> </ul> <p>Can’t agree on a name? Put the ideas on the wheel and spin for it.</p> <h2>Pick players from a bigger list</h2> <p>Have 25 people but only need 10 players? Set “Use only” to 10 and the tool first picks 10 names at random, then splits them into teams. It is handy for substitutes, limited spots on a trip or choosing who joins this week’s activity.</p> <h2>Export and share results instantly</h2> <ul> <li>Copy the teams and paste them into WhatsApp, email, docs or slides.</li> <li>Download as CSV for Excel / Google Sheets, or JSON for apps.</li> <li>Use Full width to show the teams on a projector or TV.</li> </ul> <h2>Is the team picker fair?</h2> <p>Yes. Names are shuffled with your browser’s cryptographically secure random generator (crypto.getRandomValues), not Math.random(). Which teams receive the extra person when names don’t divide evenly is random too.</p> <p>Your list stays in your browser – nothing is uploaded.</p> <h2>Frequently asked questions</h2> <h3>How many names can I add?</h3><p>Thousands. The tool works instantly even for a whole school year group.</p> <h3>Can I make random pairs?</h3><p>Yes – switch to “Members per team” and set it to 2.</p> <h3>Can I use only some of the names?</h3><p>Yes – set “Use only” to pick a random subset, e.g. 10 players out of 25.</p> <h3>Can I rename the teams?</h3><p>Tick “Custom team names” and type one name per line, e.g. Red, Blue, Green.</p> <h3>Can I shuffle again?</h3><p>Yes – press Start generating again for a completely new random draw.</p> <h3>Is my list saved?</h3><p>Your names and settings are remembered in this browser, so they are still there next time. Press Reset to go back to the default list.</p> <h3>Does the team picker work on phones?</h3><p>Yes. It works in any modern browser on phones, tablets and computers, with nothing to install.</p>
HTML;
    }

    /** Polling Wheel guide text for crawlers – the same text Polling.jsx (PollContent) shows below the poll form. */
    private function pollContent(): string
    {
        return <<<'HTML'
<p>Need a quick decision from the whole group?</p> <p>Create a poll in seconds, send one link on WhatsApp, Teams, email or a QR code on the projector, and see the answers arrive live. The results wheel grows each answer’s slice as votes come in – and you can even spin it to settle a tie.</p> <h2>How it works</h2> <ol> <li>Type your question and the answers (Yes, No, Maybe or your own).</li> <li>Press Create &amp; share poll and send the link or show the QR code.</li> <li>Everyone taps their answer – one vote per phone or computer.</li> <li>Open your private results link to watch the votes live.</li> </ol> <h2>Corporate teams</h2> <ul> <li>Pick the date for the team outing or lunch</li> <li>Quick pulse checks and stand-up questions</li> <li>Vote on ideas in workshops and town halls</li> </ul> <h2>Schools &amp; classrooms</h2> <ul> <li>Exit tickets: “Did you understand today’s lesson?”</li> <li>Let the class choose the next topic or game</li> <li>Show the QR code on the board – no accounts needed</li> </ul> <h2>College teams &amp; clubs</h2> <ul> <li>Choose fest themes, event names and T-shirt colours</li> <li>Pick meeting times for project groups</li> <li>Run fair votes for club decisions</li> </ul> <h2>Friends, family &amp; groups</h2> <ul> <li>Where should we go this weekend?</li> <li>Which movie tonight? Which restaurant?</li> <li>Trip dates, gift ideas and party plans</li> </ul> <h2>Fair and private</h2> <p>Each phone or computer can vote once. Only the person who created the poll has the results link, and can choose whether voters see results too. Ask for names only when you need them.</p> <h2>Write a good poll question</h2> <ul> <li>Ask one thing at a time: “Which day suits you for the team lunch?” is clearer than “When and where should we eat?”</li> <li>Keep answers short and different from each other, so people can choose in a second.</li> <li>Offer 2–6 answers. Too many choices split the votes and slow people down.</li> <li>Add a neutral option such as “No preference” when it helps people answer honestly.</li> <li>Say when the poll closes, so everyone votes in time.</li> </ul> <h2>20 poll question ideas</h2> <p><strong>Work:</strong> Which day for the team outing? Online or in-person meeting? Which project should we start next? Pizza or biryani for Friday lunch? How confident are you about the deadline?</p> <p><strong>School:</strong> Did you understand today’s lesson? Which topic should we review? Which book should we read next? Quiz on Monday or Friday? Which game for the last lesson?</p> <p><strong>Clubs and events:</strong> Which fest theme? Which T-shirt colour? Best time for practice? Which charity should we support? Who should host the next meeting?</p> <p><strong>Friends and family:</strong> Where should we go this weekend? Which film tonight? Beach or mountains for the holiday? Which restaurant for the birthday dinner? What time should we meet?</p> <h2>Show the poll in a meeting or class</h2> <p>Display the QR code on a projector or share your screen on a video call. People scan it with their phone camera and vote in seconds – no app or account needed. Keep the results page open on the big screen to watch the live results wheel fill up, then spin it if two answers are tied.</p> <h2>How the results wheel works</h2> <p>Every answer is a slice of the results wheel, and each slice grows as votes arrive, so the most popular answer is always the biggest. You can see the exact number of votes and the percentage for each answer, download the bar chart as an image, and spin the wheel when two answers are close – a bigger slice has a bigger chance, so the spin respects how people voted while still settling a tie.</p> <h2>Privacy tips for organisers</h2> <ul> <li>Only ask for names when you need to know who voted.</li> <li>Keep the results link to yourself if voters should not see the results.</li> <li>Avoid questions about health, money or other private topics.</li> </ul> <h2>Polling Wheel vs a show of hands</h2> <p>A show of hands is quick, but people often follow the loudest voice or vote the way their friends do. An online poll lets everyone answer privately on their own phone at the same time, so you get a more honest result. It also works for people who join remotely, and the results are counted for you automatically.</p> <h2>Frequently asked questions</h2> <h3>How many people can vote?</h3><p>Polls work for small teams and large groups alike – share the link with as many people as you need.</p> <h3>Can voters change their answer?</h3><p>Yes, if the poll creator ticks “Voters can change their vote”. They update their answer from the same phone or computer.</p> <h3>Do voters need an account?</h3><p>No. Voters only need the link or the QR code.</p> <h3>Is the Polling Wheel free?</h3><p>Yes. Creating and sharing polls is free.</p>
HTML;
    }
}
