<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Support\UrlTool;
use App\Support\LegacyPriceParser;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Extrage semantic o pagină WordPress (Elementor / ThemeREX / clasic) fără a executa nimic:
 * titlu, H1, SEO, blocuri semantice, galerii în ordine, imagini mari (srcset / lazy-load / fundaluri CSS),
 * video, PDF, embeduri, formulare, linkuri, meniuri, prețuri ca text brut. Scripturile vechi sunt eliminate.
 */
class PageExtractor
{
    private const BLOCK_TAGS = ['p', 'ul', 'ol', 'table', 'blockquote', 'pre', 'dl'];

    private const ALLOWED_INLINE = ['strong', 'b', 'em', 'i', 'u', 'a', 'br', 'sup', 'sub', 'li', 'ul', 'ol', 'p', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'blockquote', 'h2', 'h3', 'h4', 'h5', 'h6', 'dl', 'dt', 'dd'];

    private const GALLERY_WIDGETS = ['image-gallery', 'gallery', 'image-carousel', 'media-carousel', 'trx_widget_slider', 'trx_sc_slider', 'slides', 'trx_sc_images_compare'];

    private const DECOR_PATTERN = '/(decor|vector|dummy|placeholder|spinner|loader|icon[-_]|[-_]icon|flag|logo|arrow|shape|blank)\b|\/plugins\/|\/themes\/|\/emoji\//i';

    public const PRICE_REGEX = '/(?:(de la|începând de la|incepand de la|from|pre[țt](?:ul)?:?)\s*)?((?:€\s*)?\d{1,3}(?:[.,\x{00A0} ]\d{3})+(?:[.,]\d{1,2})?|(?:€\s*)?\d{3,7}(?:[.,]\d{1,2})?)\s*(EUR(?:O)?|euro|€|lei|RON)(?![a-zăâîșț])\s*(\*+)?/iu';

    private string $url = '';

    private string $locale = 'ro';

    private DOMXPath $xp;

    /** @var array<int,array<string,mixed>> */
    private array $blocks = [];

    private ?array $text = null;      // bloc rich_text curent

    private ?array $gallery = null;   // bloc gallery curent

    /** @var array<string,array<string,mixed>> */
    private array $images = [];

    private array $videos = [];

    private array $documents = [];

    private array $embeds = [];

    private array $h1 = [];

    /** @return array<string,mixed> */
    public function extract(string $html, string $url): array
    {
        $this->url = $url;
        $this->locale = UrlTool::locale($url);
        $this->blocks = $this->images = $this->videos = $this->documents = $this->embeds = $this->h1 = [];
        $this->text = $this->gallery = null;

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        $this->xp = new DOMXPath($dom);

        $challenge = ChallengeDetector::detect($html);
        $seo = $this->seo();
        $bodyClass = $this->attr('//body', 'class');
        $wpId = preg_match('/\b(?:page-id|postid)-(\d+)\b/', $bodyClass, $m) ? (int) $m[1] : null;

        // fundaluri CSS declarate în <style> (Elementor „internal css”) — doar cele din uploads
        $styleBackgrounds = [];
        foreach ($this->xp->query('//style') as $style) {
            if (preg_match_all('/([^{}]*)\{[^{}]*background(?:-image)?\s*:[^;}]*url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', $style->textContent, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $x) {
                    $abs = UrlTool::absolute($x[2], $url);
                    if ($abs && str_contains($abs, '/wp-content/uploads/') && ! preg_match(self::DECOR_PATTERN, $abs)) {
                        $styleBackgrounds[$abs] = trim($x[1]);
                    }
                }
            }
        }
        $jsonLd = [];
        foreach ($this->xp->query('//script[@type="application/ld+json"]') as $s) {
            $decoded = json_decode($s->textContent, true);
            if ($decoded) {
                $jsonLd[] = $decoded;
            }
        }

        $header = $this->xp->query('//header')->item(0);
        $footer = $this->xp->query('//footer')->item(0);
        $menu = $this->menu($header);
        $forms = $this->forms();
        $links = $this->links();
        $footerData = $this->footer($footer);
        $headerLogo = null;
        foreach ($this->xp->query('//header//img[contains(@class,"logo")]|//a[contains(@class,"logo")]//img|//*[contains(@class,"sc_layouts_logo")]//img') as $img) {
            $headerLogo = $this->bestImageUrl($img);
            if ($headerLogo) {
                break;
            }
        }
        $uiTexts = [];
        foreach ([$header, $footer] as $area) {
            if ($area) {
                foreach ($this->xp->query('.//a|.//button|.//input[@placeholder]|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6|.//span[contains(@class,"title")]', $area) as $n) {
                    $t = $n instanceof DOMElement && $n->hasAttribute('placeholder') ? $n->getAttribute('placeholder') : $this->clean($n->textContent);
                    if ($t !== '' && mb_strlen($t) < 80) {
                        $uiTexts[$t] = true;
                    }
                }
            }
        }

        $root = $this->contentRoot();
        $rawText = '';
        if ($root) {
            // embeduri bazate pe <script> (ex. tur virtual) — reținute ca date, niciodată executate
            foreach ($this->xp->query('.//script[@src]', $root) as $s) {
                $src = UrlTool::absolute($s->getAttribute('src'), $url);
                if ($src && ! UrlTool::isInternal($src) && ! preg_match('#(googleapis|gstatic|google-analytics|googletagmanager|facebook\.net|cloudflare|jquery|recaptcha)#', $src)) {
                    $data = [];
                    foreach ($s->attributes as $a) {
                        if (str_starts_with($a->name, 'data-') || in_array($a->name, ['width', 'height'], true)) {
                            $data[$a->name] = $a->value;
                        }
                    }
                    $marker = $dom->createElement('podreg-embed');
                    $marker->setAttribute('data-src', $src);
                    $marker->setAttribute('data-attrs', json_encode($data));
                    $s->parentNode->replaceChild($marker, $s);
                }
            }
        }
        foreach (iterator_to_array($this->xp->query('//script|//style|//noscript|//template|//svg|//link')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        if ($root) {
            $rawText = $this->clean($root->textContent);
            $this->walk($root);
            $this->flush();
        }
        // fundaluri: prima imagine de fundal devine candidat „hero”
        foreach ($styleBackgrounds as $bg => $selector) {
            $this->registerImage($bg, '', null, 'background', null, null);
        }
        if (! empty($seo['og']['image'])) {
            $og = UrlTool::absolute($seo['og']['image'], $url);
            if ($og && $og !== $headerLogo && ! preg_match(self::DECOR_PATTERN, $og) && ! isset($this->images[UrlTool::mediaKey($og)])) {
                $this->images[UrlTool::mediaKey($og)] = ['key' => UrlTool::mediaKey($og), 'url' => $og, 'candidates' => [$og], 'alt' => '', 'caption' => null, 'role' => 'og', 'width' => null, 'height' => null];
            }
        }

        $blocks = $this->withPriceNotes($this->blocks);
        $prices = [];
        foreach ($blocks as $b) {
            if ($b['type'] === 'price_note') {
                $prices[] = $b;
            }
        }
        $plain = $this->plainText($blocks);
        // un singur H1 = titlul paginii; mai multe H1 (pagini de categorie cu H1 pe fiecare produs) → titlul real al paginii din <title>
        $pageTitle = $this->cleanTitle($seo['title'] ?? '') ?: $this->cleanTitle($seo['og']['title'] ?? '');
        $title = count($this->h1) === 1 ? $this->h1[0] : ($pageTitle !== '' ? $pageTitle : ($this->h1[0] ?? ''));
        $shortcodes = [];
        if (preg_match_all('/\[\/?[a-z][a-z0-9_-]{2,40}(?:\s[^\]\n]{0,200})?\]/i', $plain, $sm)) {
            $shortcodes = array_values(array_unique($sm[0]));
        }
        $imageKeys = array_keys($this->images);

        return [
            'url' => $url,
            'locale' => $this->locale,
            'html_lang' => $this->attr('//html', 'lang'),
            'wp_id' => $wpId,
            'body_class' => $bodyClass,
            'builder' => str_contains($bodyClass, 'elementor-page') ? 'elementor' : (str_contains($html, 'wp-block-') ? 'gutenberg' : 'classic'),
            'is_challenge' => $challenge !== null,
            'challenge_reason' => $challenge,
            'title' => $title !== '' ? $title : null,
            'h1' => $this->h1,
            'seo' => $seo,
            'json_ld' => $jsonLd,
            'blocks' => $blocks,
            'text' => $plain,
            'raw_text_length' => mb_strlen($rawText),
            'images' => array_values($this->images),
            'videos' => $this->videos,
            'documents' => $this->documents,
            'embeds' => $this->embeds,
            'forms' => $forms,
            'links' => $links,
            'menu' => $menu,
            'footer' => $footerData,
            'logo' => $headerLogo,
            'ui_texts' => array_keys($uiTexts),
            'prices' => $prices,
            'asterisk_notes' => $this->asteriskNotes($plain),
            'shortcodes' => $shortcodes,
            'extract_hash' => hash('sha256', json_encode([$title, $seo['title'] ?? null, $seo['description'] ?? null, $plain, $imageKeys, array_column($this->videos, 'url'), array_column($this->embeds, 'src')], JSON_UNESCAPED_UNICODE)),
        ];
    }

    // ------------------------------------------------------------------ SEO / structură

    private function seo(): array
    {
        $seo = ['title' => $this->clean($this->xp->query('//title')->item(0)?->textContent ?? ''), 'description' => null, 'canonical' => null, 'robots' => null, 'og' => [], 'twitter' => [], 'hreflang' => []];
        foreach ($this->xp->query('//meta[@name or @property]') as $m) {
            $name = strtolower($m->getAttribute('name') ?: $m->getAttribute('property'));
            $content = $this->clean($m->getAttribute('content'));
            if ($name === 'description') {
                $seo['description'] = $content;
            } elseif ($name === 'robots') {
                $seo['robots'] = $content;
            } elseif (str_starts_with($name, 'og:')) {
                $seo['og'][substr($name, 3)] ??= $content;
            } elseif (str_starts_with($name, 'twitter:')) {
                $seo['twitter'][substr($name, 8)] ??= $content;
            }
        }
        foreach ($this->xp->query('//link[@rel]') as $l) {
            $rel = strtolower($l->getAttribute('rel'));
            if ($rel === 'canonical') {
                $seo['canonical'] = $l->getAttribute('href');
            } elseif ($rel === 'alternate' && $l->getAttribute('hreflang')) {
                $seo['hreflang'][strtolower($l->getAttribute('hreflang'))] = $l->getAttribute('href');
            }
        }

        return $seo;
    }

    private function contentRoot(): ?DOMElement
    {
        foreach (['//div[contains(concat(" ",normalize-space(@class)," ")," page_content_wrap ")]', '//main', '//article', '//div[@id="content"]', '//div[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]', '//body'] as $q) {
            $n = $this->xp->query($q)->item(0);
            if ($n instanceof DOMElement) {
                return $n;
            }
        }

        return null;
    }

    private function menu(?DOMNode $header): array
    {
        $ul = null;
        foreach (['.//nav//ul[contains(@class,"menu") or contains(@class,"nav")]', './/nav//ul', './/ul[contains(@class,"menu")]'] as $q) {
            $ul = $header ? $this->xp->query($q, $header)->item(0) : null;
            if ($ul) {
                break;
            }
        }
        $ul ??= $this->xp->query('//nav//ul')->item(0);

        return $ul ? $this->menuItems($ul) : [];
    }

    private function menuItems(DOMNode $ul): array
    {
        $items = [];
        foreach ($ul->childNodes as $li) {
            if (! $li instanceof DOMElement || strtolower($li->nodeName) !== 'li') {
                continue;
            }
            $a = $this->xp->query('./a|./*[not(self::ul)]/a', $li)->item(0);
            $sub = $this->xp->query('./ul|./div/ul', $li)->item(0);
            $label = $a ? $this->clean($a->textContent) : $this->clean($li->firstChild?->textContent ?? '');
            $href = $a instanceof DOMElement ? UrlTool::absolute($a->getAttribute('href'), $this->url) : null;
            if ($label === '' && ! $href) {
                continue;
            }
            $items[] = ['label' => $label, 'url' => $href, 'children' => $sub ? $this->menuItems($sub) : []];
        }

        return $items;
    }

    private function footer(?DOMNode $footer): array
    {
        if (! $footer) {
            return ['links' => [], 'texts' => [], 'contacts' => []];
        }
        $links = [];
        $contacts = [];
        foreach ($this->xp->query('.//a[@href]', $footer) as $a) {
            $href = trim($a->getAttribute('href'));
            $label = $this->clean($a->textContent);
            if (preg_match('#^(mailto:|tel:)#i', $href)) {
                $contacts[] = $href;

                continue;
            }
            $abs = UrlTool::absolute($href, $this->url);
            if ($abs) {
                $links[] = ['label' => $label, 'url' => $abs];
            }
        }
        $texts = [];
        foreach ($this->xp->query('.//p|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6|.//li|.//span[contains(@class,"title")]', $footer) as $n) {
            $t = $this->clean($n->textContent);
            if ($t !== '' && mb_strlen($t) < 300) {
                $texts[$t] = true;
            }
        }

        return ['links' => $links, 'texts' => array_keys($texts), 'contacts' => array_values(array_unique($contacts))];
    }

    private function forms(): array
    {
        $out = [];
        foreach ($this->xp->query('//form') as $f) {
            $fields = [];
            foreach ($this->xp->query('.//input|.//select|.//textarea', $f) as $i) {
                $name = $i->getAttribute('name') ?: $i->getAttribute('id');
                if ($name !== '' && ! in_array($i->getAttribute('type'), ['hidden', 'submit'], true)) {
                    $fields[] = $name;
                }
            }
            $class = $f->getAttribute('class').' '.$f->getAttribute('id');
            $ancestors = '';
            for ($p = $f->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
                $ancestors .= ' '.$p->getAttribute('class').' '.$p->getAttribute('id');
            }
            $kind = match (true) {
                str_contains($class, 'search') || in_array('s', $fields, true) => 'search',
                (bool) preg_match('/configurator/i', $class.$ancestors) => 'configurator',
                (bool) preg_match('/woocommerce|cart|checkout|login|register/i', $class) => 'woocommerce',
                (bool) preg_match('/newsletter|mailchimp|subscribe/i', $class.$ancestors) => 'newsletter',
                (bool) preg_match('/contact|wpcf7|wpforms|podreg|sc_form|elementor-form/i', $class.$ancestors) => 'contact',
                default => 'unknown',
            };
            $out[] = ['kind' => $kind, 'action' => $f->getAttribute('action') ?: null, 'method' => strtolower($f->getAttribute('method') ?: 'get'), 'id' => $f->getAttribute('id') ?: null, 'class' => trim($f->getAttribute('class')) ?: null, 'fields' => array_values(array_unique($fields))];
        }

        return $out;
    }

    private function links(): array
    {
        $out = [];
        foreach ($this->xp->query('//a[@href]') as $a) {
            $raw = trim($a->getAttribute('href'));
            if (preg_match('#^(mailto:|tel:)#i', $raw)) {
                $out['contact|'.$raw] = ['url' => $raw, 'text' => $this->clean($a->textContent), 'area' => 'contact', 'internal' => false];

                continue;
            }
            $abs = UrlTool::absolute($raw, $this->url);
            if (! $abs) {
                continue;
            }
            $area = 'content';
            for ($p = $a->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
                $tag = strtolower($p->nodeName);
                if ($tag === 'header' || $tag === 'nav') {
                    $area = 'header';
                    break;
                }
                if ($tag === 'footer') {
                    $area = 'footer';
                    break;
                }
            }
            $out[$area.'|'.$abs] ??= ['url' => $abs, 'text' => mb_substr($this->clean($a->textContent), 0, 120), 'area' => $area, 'internal' => UrlTool::isInternal($abs)];
        }

        return array_values($out);
    }

    // ------------------------------------------------------------------ blocuri

    private function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText) {
                $t = $this->clean($child->textContent);
                if ($t !== '' && mb_strlen($t) > 1) {
                    $this->appendHtml('<p>'.e($t).'</p>');
                }

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            $class = ' '.$child->getAttribute('class').' ';
            if (in_array($tag, ['header', 'footer', 'nav', 'aside-menu'], true) || str_contains($class, ' screen-reader-text ') || str_contains($class, ' elementor-screen-only ')) {
                continue;
            }
            $widget = explode('.', $child->getAttribute('data-widget_type'))[0];
            if ($widget !== '') {
                if (in_array($widget, ['spacer', 'divider', 'menu-anchor', 'trx_sc_layouts_search', 'trx_sc_layouts_menu', 'trx_sc_layouts_cart'], true)) {
                    continue;
                }
                if ($widget === 'video') {
                    $this->videoWidget($child);

                    continue;
                }
                if (in_array($widget, ['accordion', 'toggle', 'nested-accordion', 'trx_sc_accordionposts'], true) && $this->faqWidget($child)) {
                    continue;
                }
                if (in_array($widget, self::GALLERY_WIDGETS, true)) {
                    $this->flush();
                    $this->walk($child);
                    if ($this->gallery) {
                        $this->gallery['layout'] = str_contains($widget, 'slider') || str_contains($widget, 'carousel') || $widget === 'slides' ? 'slider' : 'grid';
                    }
                    $this->flush();

                    continue;
                }
            }
            if ($tag === 'podreg-embed') {
                $this->flush();
                $src = $child->getAttribute('data-src');
                $embed = ['type' => 'embed', 'provider' => (string) parse_url($src, PHP_URL_HOST), 'src' => $src, 'via' => 'script', 'attrs' => json_decode($child->getAttribute('data-attrs'), true) ?: []];
                $this->embeds[] = $embed;
                $this->blocks[] = $embed;

                continue;
            }
            if (preg_match('/^h([1-6])$/', $tag, $m)) {
                $text = $this->clean($child->textContent);
                if ($text === '') {
                    continue;
                }
                if ($m[1] === '1') {
                    $this->h1[] = $text;
                }
                $this->flush();
                $this->text = ['type' => 'rich_text', 'heading' => ['level' => (int) $m[1], 'text' => $text], 'html' => ''];

                continue;
            }
            if ($tag === 'table') {
                $rows = $this->tableRows($child);
                $this->flush();
                if ($rows) {
                    $this->blocks[] = ['type' => 'specs_table', 'rows' => $rows];
                }

                continue;
            }
            if (in_array($tag, self::BLOCK_TAGS, true)) {
                // imagini în interiorul paragrafelor
                foreach ($this->xp->query('.//img', $child) as $img) {
                    $this->imageNode($img);
                }
                $html = $this->sanitize($child);
                if ($html !== '' && $this->clean(strip_tags($html)) !== '') {
                    $this->appendHtml($html);
                }

                continue;
            }
            if ($tag === 'img') {
                $this->imageNode($child);

                continue;
            }
            if ($tag === 'figure') {
                $img = $this->xp->query('.//img', $child)->item(0);
                $cap = $this->xp->query('.//figcaption', $child)->item(0);
                if ($img instanceof DOMElement) {
                    $a = $this->xp->query('.//a[@href][.//img]', $child)->item(0);
                    $this->imageNode($img, $cap ? $this->clean($cap->textContent) : null, $a instanceof DOMElement ? UrlTool::absolute($a->getAttribute('href'), $this->url) : null);

                    continue;
                }
            }
            if ($tag === 'video') {
                $this->addVideo($child->getAttribute('src') ?: ($this->xp->query('.//source', $child)->item(0)?->getAttribute('src') ?? ''), $child->getAttribute('poster') ?: null, 'self');

                continue;
            }
            if ($tag === 'iframe') {
                $src = UrlTool::absolute($child->getAttribute('src') ?: $child->getAttribute('data-src'), $this->url);
                if ($src) {
                    $this->flush();
                    $host = (string) parse_url($src, PHP_URL_HOST);
                    if (preg_match('/youtube|youtu\.be|vimeo/', $host)) {
                        $this->addVideo($src, null, str_contains($host, 'vimeo') ? 'vimeo' : 'youtube');
                    } else {
                        $embed = ['type' => 'embed', 'provider' => $host, 'src' => $src, 'via' => 'iframe', 'title' => $child->getAttribute('title') ?: null];
                        $this->embeds[] = $embed;
                        $this->blocks[] = $embed;
                    }
                }

                continue;
            }
            if ($tag === 'form') {
                $this->flush();
                $this->blocks[] = ['type' => 'cta', 'form' => true, 'label' => 'Formular', 'form_id' => $child->getAttribute('id') ?: null, 'note' => 'Formular din pagina veche — se înlocuiește cu formularul noii aplicații (LeadIntake).'];

                continue;
            }
            if ($tag === 'a') {
                $href = UrlTool::absolute($child->getAttribute('href'), $this->url);
                $img = $this->xp->query('.//img', $child)->item(0);
                if ($img instanceof DOMElement) {
                    $this->imageNode($img, null, $href);

                    continue;
                }
                $label = $this->clean($child->textContent);
                if ($label === '' || preg_match('/^scroll down$/i', $label)) {
                    continue;
                }
                if ($href && UrlTool::isMedia($href) && UrlTool::mediaKind($href) !== 'image') {
                    $this->addDocument($href, $label);
                }
                if (preg_match('/button|btn/i', $class) || ! $this->text) {
                    $this->flush();
                    $this->blocks[] = ['type' => 'cta', 'label' => $label, 'url' => $href, 'raw_href' => $child->getAttribute('href')];
                } else {
                    $this->appendHtml('<p><a href="'.e((string) $href).'">'.e($label).'</a></p>');
                }

                continue;
            }
            if ($tag === 'br' || $tag === 'hr' || $tag === 'input' || $tag === 'button' || $tag === 'select') {
                continue;
            }
            // fundal inline
            if (preg_match('/background(?:-image)?\s*:[^;]*url\(\s*[\'"]?([^\'")]+)/i', $child->getAttribute('style'), $bg)) {
                $abs = UrlTool::absolute($bg[1], $this->url);
                if ($abs) {
                    $this->registerImage($abs, '', null, 'background', null, null);
                }
            }
            foreach (['data-bg', 'data-background', 'data-lazy-background', 'data-thumb'] as $attr) {
                if ($attr !== 'data-thumb' && ($v = $child->getAttribute($attr)) && preg_match('#\.(jpe?g|png|webp)#i', $v)) {
                    $abs = UrlTool::absolute($v, $this->url);
                    if ($abs) {
                        $this->registerImage($abs, '', null, 'background', null, null);
                    }
                }
            }
            if ($this->isInlineOnly($child)) {
                $t = $this->clean($child->textContent);
                if ($t !== '' && ! preg_match('/^scroll down$/i', $t)) {
                    if (str_contains($class, 'subtitle')) {
                        $this->flush();
                        $this->text = ['type' => 'rich_text', 'eyebrow' => $t, 'html' => ''];
                    } else {
                        $html = $this->sanitizeChildren($child);
                        $this->appendHtml('<p>'.$html.'</p>');
                    }
                }

                continue;
            }
            $this->walk($child);
        }
    }

    private function isInlineOnly(DOMElement $el): bool
    {
        return $this->xp->query('.//div|.//p|.//ul|.//ol|.//table|.//img|.//section|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6|.//figure|.//iframe|.//video|.//form|.//a|.//podreg-embed|.//li|.//article|.//blockquote', $el)->length === 0;
    }

    private function appendHtml(string $html): void
    {
        if ($this->gallery) {
            $this->flushGallery();
        }
        $this->text ??= ['type' => 'rich_text', 'html' => ''];
        $this->text['html'] .= $html;
    }

    private function flushGallery(): void
    {
        if ($this->gallery && $this->gallery['images']) {
            $this->blocks[] = $this->gallery;
        }
        $this->gallery = null;
    }

    private function flush(): void
    {
        if ($this->text && (($this->text['html'] ?? '') !== '' || isset($this->text['heading']) || isset($this->text['eyebrow']))) {
            if (isset($this->text['eyebrow']) && ! isset($this->text['heading']) && $this->text['html'] === '') {
                $this->text['html'] = '<p>'.e($this->text['eyebrow']).'</p>';
                unset($this->text['eyebrow']);
            }
            $this->blocks[] = $this->text;
        }
        $this->text = null;
        $this->flushGallery();
    }

    private function imageNode(DOMElement $img, ?string $caption = null, ?string $linkHref = null): void
    {
        $candidates = $this->imageCandidates($img, $linkHref);
        if (! $candidates) {
            return;
        }
        $url = $candidates[0];
        $w = (int) $img->getAttribute('width') ?: null;
        if (preg_match(self::DECOR_PATTERN, $url) || ($w !== null && $w < 100)) {
            return;
        }
        $alt = $this->clean($img->getAttribute('alt'));
        if ($caption === null) {
            // legenda galeriei WP: <figcaption> în același <figure>
            for ($p = $img->parentNode, $i = 0; $p instanceof DOMElement && $i < 4; $p = $p->parentNode, $i++) {
                if (strtolower($p->nodeName) === 'figure') {
                    $cap = $this->xp->query('.//figcaption', $p)->item(0);
                    $caption = $cap ? $this->clean($cap->textContent) : null;
                    break;
                }
            }
        }
        $key = $this->registerImage($url, $alt, $caption, 'content', $w, (int) $img->getAttribute('height') ?: null, $candidates, $this->clean($img->getAttribute('title')) ?: null);
        if ($this->text) {
            // textul precedă imaginea: închidem blocul de text, galeria urmează în ordinea din pagină
            $text = $this->text;
            $this->text = null;
            if (($text['html'] ?? '') !== '' || isset($text['heading']) || isset($text['eyebrow'])) {
                $this->blocks[] = $text;
            }
        }
        $this->gallery ??= ['type' => 'gallery', 'layout' => 'grid', 'images' => []];
        foreach ($this->gallery['images'] as $existing) {
            if ($existing['media_key'] === $key) {
                return;
            }
        }
        $entry = ['media_key' => $key, 'url' => $this->images[$key]['url'], 'alt' => $alt, 'caption' => $caption];
        if ($linkHref && ! UrlTool::isMedia($linkHref)) {
            $entry['link'] = $linkHref;
        }
        $this->gallery['images'][] = $entry;
    }

    /** @return string[] URL-uri candidate, cel mai mare întâi */
    private function imageCandidates(DOMElement $img, ?string $linkHref): array
    {
        $scored = [];
        $add = function (?string $u, int $score) use (&$scored) {
            $abs = $u ? UrlTool::absolute($u, $this->url) : null;
            if ($abs && ! str_starts_with($u, 'data:') && in_array(UrlTool::ext($abs), UrlTool::IMAGE_EXT, true)) {
                $scored[$abs] = max($scored[$abs] ?? 0, $score);
            }
        };
        if ($linkHref) {
            $add($linkHref, 100000);
        }
        foreach (['data-lazyload', 'data-large_image', 'data-full', 'data-orig-file', 'data-large-file'] as $a) {
            $add($img->getAttribute($a) ?: null, 90000);
        }
        foreach (['srcset', 'data-srcset', 'data-lazy-srcset'] as $a) {
            foreach (explode(',', $img->getAttribute($a)) as $part) {
                if (preg_match('/^\s*(\S+)\s+(\d+)w/', $part, $m)) {
                    $add($m[1], (int) $m[2]);
                } elseif (preg_match('/^\s*(\S+)\s+([\d.]+)x/', $part, $m)) {
                    $add($m[1], (int) ((float) $m[2] * 1000));
                }
            }
        }
        foreach (['data-src', 'data-lazy-src', 'data-original', 'src'] as $a) {
            $add($img->getAttribute($a) ?: null, (int) $img->getAttribute('width') ?: 1);
        }
        arsort($scored);

        return array_keys($scored);
    }

    private function bestImageUrl(DOMElement $img): ?string
    {
        return $this->imageCandidates($img, null)[0] ?? null;
    }

    private function registerImage(string $url, string $alt, ?string $caption, string $role, ?int $w, ?int $h, array $candidates = [], ?string $title = null): string
    {
        $key = UrlTool::mediaKey($url);
        $original = UrlTool::stripSizeSuffix($url);
        $all = array_values(array_unique(array_filter([$original, $url, ...$candidates])));
        if (! isset($this->images[$key])) {
            $name = strtolower(basename($original).' '.$alt.' '.$title);
            if ($role === 'content' && preg_match('/\b(plan|planuri|schita|schiță|releveu|parter|etaj|mansarda|mezanin|sectiune|fatada)\b|\bplan[-_ ]/u', str_replace(['-', '_'], ' ', $name))) {
                $role = 'plan';
            }
            $this->images[$key] = ['key' => $key, 'url' => $url, 'candidates' => $all, 'alt' => $alt, 'caption' => $caption, 'title' => $title, 'role' => $role, 'width' => $w, 'height' => $h];
        } elseif ($alt !== '' && $this->images[$key]['alt'] === '') {
            $this->images[$key]['alt'] = $alt;
        }

        return $key;
    }

    private function videoWidget(DOMElement $w): void
    {
        $settings = json_decode($w->getAttribute('data-settings'), true) ?: [];
        $url = $settings['youtube_url'] ?? $settings['vimeo_url'] ?? $settings['dailymotion_url'] ?? null;
        $video = $this->xp->query('.//video', $w)->item(0);
        $iframe = $this->xp->query('.//iframe', $w)->item(0);
        $poster = null;
        $overlay = $this->xp->query('.//*[contains(@class,"elementor-custom-embed-image-overlay")]', $w)->item(0);
        if ($overlay instanceof DOMElement && preg_match('/url\(\s*[\'"]?([^\'")]+)/', $overlay->getAttribute('style'), $m)) {
            $poster = $m[1];
        }
        if ($video instanceof DOMElement) {
            $this->addVideo($video->getAttribute('src') ?: ($this->xp->query('.//source', $video)->item(0)?->getAttribute('src') ?? ''), $video->getAttribute('poster') ?: $poster, 'self');
        } elseif ($url) {
            $this->addVideo($url, $poster, str_contains($url, 'vimeo') ? 'vimeo' : 'youtube');
        } elseif ($iframe instanceof DOMElement) {
            $this->addVideo($iframe->getAttribute('src') ?: $iframe->getAttribute('data-src'), $poster, 'iframe');
        }
    }

    private function addVideo(string $src, ?string $poster, string $provider): void
    {
        $abs = UrlTool::absolute($src, $this->url);
        if (! $abs) {
            return;
        }
        $this->flush();
        $posterAbs = $poster ? UrlTool::absolute($poster, $this->url) : null;
        $video = ['type' => 'video', 'provider' => $provider, 'url' => $abs, 'poster' => $posterAbs, 'media_key' => $provider === 'self' ? UrlTool::mediaKey($abs) : null];
        $this->videos[] = $video;
        $this->blocks[] = $video;
        if ($posterAbs) {
            $this->registerImage($posterAbs, '', null, 'poster', null, null);
        }
    }

    private function addDocument(string $url, string $label): void
    {
        $this->documents[UrlTool::mediaKey($url)] = ['url' => $url, 'label' => $label, 'kind' => UrlTool::mediaKind($url), 'media_key' => UrlTool::mediaKey($url)];
        $this->documents = array_values(array_column($this->documents, null, 'media_key'));
    }

    private function faqWidget(DOMElement $w): bool
    {
        $items = [];
        $titles = $this->xp->query('.//*[contains(@class,"elementor-tab-title") or contains(@class,"e-n-accordion-item-title")]', $w);
        $contents = $this->xp->query('.//*[contains(@class,"elementor-tab-content")]|.//details/*[not(self::summary)]', $w);
        foreach ($titles as $i => $t) {
            $c = $contents->item($i);
            $q = $this->clean($t->textContent);
            if ($q !== '') {
                $items[] = ['question' => $q, 'answer' => $c ? $this->sanitizeChildren($c) : ''];
            }
        }
        if (! $items) {
            return false;
        }
        $this->flush();
        $this->blocks[] = ['type' => 'faq', 'items' => $items];

        return true;
    }

    private function tableRows(DOMElement $table): array
    {
        $rows = [];
        foreach ($this->xp->query('.//tr', $table) as $tr) {
            $cells = [];
            foreach ($this->xp->query('./th|./td', $tr) as $td) {
                $cells[] = $this->clean($td->textContent);
            }
            if (array_filter($cells, fn ($c) => $c !== '')) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------ igienizare

    private function sanitize(DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return e(preg_replace('/\s+/u', ' ', $node->textContent));
        }
        if (! $node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, ['script', 'style', 'iframe', 'form', 'input', 'button', 'img', 'svg', 'noscript', 'object', 'embed'], true)) {
            return '';
        }
        $inner = $this->sanitizeChildren($node);
        if ($tag === 'br') {
            return '<br>';
        }
        if (! in_array($tag, self::ALLOWED_INLINE, true)) {
            return $inner;
        }
        if (trim(strip_tags($inner)) === '' && ! in_array($tag, ['td', 'th'], true)) {
            return '';
        }
        if ($tag === 'b') {
            $tag = 'strong';
        } elseif ($tag === 'i') {
            $tag = 'em';
        }
        if ($tag === 'a') {
            $href = UrlTool::absolute($node->getAttribute('href'), $this->url);
            $raw = trim($node->getAttribute('href'));
            if (! $href && preg_match('#^(mailto:|tel:)#i', $raw)) {
                $href = $raw;
            }
            if ($href && UrlTool::isMedia($href) && UrlTool::mediaKind($href) !== 'image') {
                $this->addDocument($href, $this->clean($node->textContent));
            }

            return $href ? '<a href="'.e($href).'">'.$inner.'</a>' : $inner;
        }

        return "<$tag>".trim($inner)."</$tag>";
    }

    private function sanitizeChildren(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $c) {
            $out .= $this->sanitize($c);
        }

        return trim(preg_replace('/\s+/u', ' ', $out));
    }

    // ------------------------------------------------------------------ prețuri / text

    /** Inserează blocuri price_note (text brut, niciodată convertit automat) după blocurile care conțin sume. */
    private function withPriceNotes(array $blocks): array
    {
        $out = [];
        $seen = [];
        foreach ($blocks as $b) {
            $out[] = $b;
            if ($b['type'] !== 'rich_text' && $b['type'] !== 'specs_table') {
                continue;
            }
            $text = $b['type'] === 'rich_text'
                ? trim(($b['heading']['text'] ?? '').' '.$this->clean(html_entity_decode(strip_tags(str_replace(['</p>', '</li>', '<br>'], ' ', $b['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                : implode(' ', array_map(fn ($r) => implode(' ', $r), $b['rows']));
            foreach (self::findPrices($text) as $p) {
                if (isset($seen[$p['raw']])) {
                    continue;
                }
                $seen[$p['raw']] = true;
                $out[] = ['type' => 'price_note'] + $p;
            }
        }

        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public static function findPrices(string $text): array
    {
        $found = [];
        if (! preg_match_all(self::PRICE_REGEX, $text, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($mm as $m) {
            $number = trim($m[2][0]);
            $currencyRaw = $m[3][0];
            $raw = trim($number.' '.$currencyRaw.($m[4][0] ?? ''));
            $offset = $m[0][1];
            $context = trim(mb_strcut($text, max(0, $offset - 110), 110 + strlen($m[0][0]) + 110));
            $parsed = LegacyPriceParser::parse($raw);
            $near = mb_strtolower(mb_strcut($text, max(0, $offset - 60), 60 + strlen($m[0][0]) + 90));
            $vat = match (true) {
                (bool) preg_match('/f[ăa]r[ăa]\s+tva|\+\s*tva|excl\.?\s*tva|without vat|excl\.? vat|\+\s*vat/u', $near) => 'excluded',
                (bool) preg_match('/cu\s+tva|tva\s+inclus|incl\.?\s*tva|vat incl/u', $near) => 'included',
                default => 'unknown',
            };
            $found[] = [
                'raw' => $raw,
                'currency' => $parsed['currency'],
                'amount_minor' => $parsed['amount_minor'],
                'ambiguity' => $parsed['ambiguity'],
                'candidates' => $parsed['candidates'],
                'has_asterisk' => $parsed['has_asterisk'],
                'is_from' => (bool) preg_match('/de la|începând|incepand|from/iu', $m[1][0] ?? '') || (bool) preg_match('/(de la|from)\s*$/iu', mb_strcut($text, max(0, $offset - 12), 12)),
                'vat_mode' => $vat,
                'context' => $context,
            ];
        }

        return $found;
    }

    private function asteriskNotes(string $plain): array
    {
        $notes = [];
        foreach (preg_split('/\R/u', $plain) as $line) {
            $line = trim($line);
            if (preg_match('/^\*+\s*\S/u', $line)) {
                $notes[] = mb_substr($line, 0, 400);
            }
        }

        return $notes;
    }

    private function plainText(array $blocks): string
    {
        $lines = [];
        foreach ($blocks as $b) {
            switch ($b['type']) {
                case 'rich_text':
                    if (isset($b['eyebrow'])) {
                        $lines[] = $b['eyebrow'];
                    }
                    if (isset($b['heading'])) {
                        $lines[] = $b['heading']['text'];
                    }
                    $html = preg_replace('#</(p|li|h[2-6]|tr|blockquote|dd|dt)>|<br>#i', "\n", $b['html']);
                    foreach (explode("\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $l) {
                        if (($l = $this->clean($l)) !== '') {
                            $lines[] = $l;
                        }
                    }
                    break;
                case 'specs_table':
                    foreach ($b['rows'] as $r) {
                        $lines[] = implode(' | ', $r);
                    }
                    break;
                case 'cta':
                    $lines[] = '» '.($b['label'] ?? '');
                    break;
                case 'faq':
                    foreach ($b['items'] as $i) {
                        $lines[] = $i['question'];
                        $lines[] = $this->clean(html_entity_decode(strip_tags($i['answer']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                    break;
            }
        }

        return implode("\n", $lines);
    }

    private function cleanTitle(string $title): string
    {
        return trim(preg_split('/\s+[–—|-]\s+PODREG\b/u', $title)[0] ?? $title);
    }

    private function clean(?string $s): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $s));
    }

    private function attr(string $query, string $attr): string
    {
        $n = $this->xp->query($query)->item(0);

        return $n instanceof DOMElement ? $n->getAttribute($attr) : '';
    }
}
