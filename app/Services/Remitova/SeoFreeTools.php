<?php

namespace App\Services\Remitova;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

/** Deterministic SEO utilities; these tools inspect user-supplied text and never fetch arbitrary URLs. */
class SeoFreeTools
{
    /** @return array<string, array{label:string,help:string}> */
    public function tools(): array
    {
        return [
            'title_length' => ['label' => 'Title tag length checker', 'help' => 'Paste a candidate title in Title.'],
            'description_length' => ['label' => 'Meta description checker', 'help' => 'Paste a candidate description in Description.'],
            'serp_preview' => ['label' => 'SERP snippet preview', 'help' => 'Enter Title, Description and Page URL.'],
            'slug_generator' => ['label' => 'URL slug generator', 'help' => 'Enter source text in Content.'],
            'word_counter' => ['label' => 'Word and character counter', 'help' => 'Paste text in Content.'],
            'keyword_density' => ['label' => 'Keyword density checker', 'help' => 'Paste text in Content and a phrase in Keyword.'],
            'readability' => ['label' => 'Readability estimate', 'help' => 'Paste English text in Content.'],
            'heading_audit' => ['label' => 'Heading hierarchy audit', 'help' => 'Paste HTML in HTML.'],
            'image_alt_audit' => ['label' => 'Image alt-text audit', 'help' => 'Paste HTML in HTML.'],
            'link_audit' => ['label' => 'Link count audit', 'help' => 'Paste HTML in HTML and the page URL in Page URL.'],
            'canonical_check' => ['label' => 'Canonical tag checker', 'help' => 'Paste HTML in HTML.'],
            'robots_meta_check' => ['label' => 'Robots meta checker', 'help' => 'Paste HTML in HTML.'],
            'open_graph_check' => ['label' => 'Open Graph tag checker', 'help' => 'Paste HTML in HTML.'],
            'twitter_card_check' => ['label' => 'Twitter/X card checker', 'help' => 'Paste HTML in HTML.'],
            'jsonld_validator' => ['label' => 'JSON-LD syntax validator', 'help' => 'Paste one JSON-LD object or array in Content.'],
            'sitemap_builder' => ['label' => 'XML sitemap builder', 'help' => 'Paste one absolute URL per line in URLs (maximum 500).'],
            'robots_builder' => ['label' => 'robots.txt builder', 'help' => 'Enter Sitemap URL; optional disallow paths, one per line, in Content.'],
            'hreflang_builder' => ['label' => 'hreflang snippet builder', 'help' => 'Paste one language=absolute-url pair per line in URLs.'],
            'redirect_builder' => ['label' => '301 redirect rule builder', 'help' => 'Paste /old-path -> /new-path or full URL per line in Content.'],
            'utm_builder' => ['label' => 'Campaign URL builder', 'help' => 'Enter Page URL and campaign tags in Keyword, Title and Description.'],
        ];
    }

    /** @param array<string, string> $input @return array{tool:string,summary:string,output:string,rows:array<int,array{label:string,value:string}>} */
    public function run(string $tool, array $input): array
    {
        $catalog = $this->tools();
        if (! isset($catalog[$tool])) {
            throw new InvalidArgumentException('Select one of the available SEO tools.');
        }
        $title = $catalog[$tool]['label'];
        $rows = [];
        $output = '';
        $summary = '';
        $text = trim((string) ($input['content'] ?? ''));

        switch ($tool) {
            case 'title_length':
                $value = trim((string) ($input['title'] ?? ''));
                $length = mb_strlen($value);
                $rows = [['label' => 'Characters', 'value' => (string) $length], ['label' => 'Guidance', 'value' => $length >= 30 && $length <= 60 ? 'Within the common 30–60 character range' : 'Review length; display varies by query and device']];
                $output = $value;
                $summary = 'Length is an editorial guide, not a guaranteed search display.';
                break;
            case 'description_length':
                $value = trim((string) ($input['description'] ?? ''));
                $length = mb_strlen($value);
                $rows = [['label' => 'Characters', 'value' => (string) $length], ['label' => 'Guidance', 'value' => $length >= 120 && $length <= 160 ? 'Within the common 120–160 character range' : 'Review length; search engines may rewrite snippets']];
                $output = $value;
                $summary = 'Search engines choose snippets dynamically; a length target is not a ranking guarantee.';
                break;
            case 'serp_preview':
                $value = trim((string) ($input['title'] ?? '')).'\n'.trim((string) ($input['page_url'] ?? '')).'\n'.trim((string) ($input['description'] ?? ''));
                $rows = [['label' => 'Title characters', 'value' => (string) mb_strlen((string) ($input['title'] ?? ''))], ['label' => 'Description characters', 'value' => (string) mb_strlen((string) ($input['description'] ?? ''))]];
                $output = $value;
                $summary = 'Plain-text preview only. Real SERP layouts and rewrites vary by query, device and location.';
                break;
            case 'slug_generator':
                $output = trim((string) preg_replace('/-+/', '-', trim((string) preg_replace('/[^\pL\pN]+/u', '-', mb_strtolower($text)), '-')));
                $summary = $output === '' ? 'Enter text to create a URL slug.' : 'Review the slug for readability and avoid changing established URLs without redirects.';
                break;
            case 'word_counter':
                $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $rows = [['label' => 'Words', 'value' => (string) count($words)], ['label' => 'Characters', 'value' => (string) mb_strlen($text)], ['label' => 'Characters without spaces', 'value' => (string) mb_strlen((string) preg_replace('/\s+/u', '', $text))], ['label' => 'Sentences (approx.)', 'value' => (string) max(0, preg_match_all('/[.!?]+(?=\s|$)/u', $text))]];
                $summary = 'Counts are approximate and use whitespace-delimited words.';
                break;
            case 'keyword_density':
                $keyword = mb_strtolower(trim((string) ($input['keyword'] ?? '')));
                $normalized = mb_strtolower($text);
                $words = preg_split('/[^\pL\pN]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $termWords = preg_split('/[^\pL\pN]+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if ($keyword === '' || $termWords === [] || $words === []) throw new InvalidArgumentException('Enter both body text and a keyword phrase.');
                $haystack = ' '.implode(' ', $words).' ';
                $needle = ' '.implode(' ', $termWords).' ';
                $occurrences = substr_count($haystack, $needle);
                $rows = [['label' => 'Word count', 'value' => (string) count($words)], ['label' => 'Exact phrase occurrences', 'value' => (string) $occurrences], ['label' => 'Estimated phrase density', 'value' => number_format(($occurrences * count($termWords) / count($words)) * 100, 2).'%']];
                $summary = 'Use naturally written copy; there is no universally optimal keyword density.';
                break;
            case 'readability':
                $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $sentences = max(1, preg_match_all('/[.!?]+(?=\s|$)/u', $text) ?: 0);
                $syllables = $this->estimateSyllables($text);
                $wordCount = max(1, count($words));
                $score = 206.835 - 1.015 * ($wordCount / $sentences) - 84.6 * ($syllables / $wordCount);
                $rows = [['label' => 'Words', 'value' => (string) count($words)], ['label' => 'Sentences', 'value' => (string) $sentences], ['label' => 'Estimated Flesch score', 'value' => number_format($score, 1)]];
                $summary = 'English-language heuristic only. Syllable counting is approximate and should not replace editorial review.';
                break;
            case 'heading_audit':
                $xpath = $this->xpath($input['html'] ?? '');
                $last = 0;
                foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $node) {
                    $level = (int) substr(strtolower($node->nodeName), 1);
                    $label = trim((string) $node->textContent);
                    $rows[] = ['label' => strtoupper($node->nodeName), 'value' => $label === '' ? '[empty heading]' : $label];
                    if ($last > 0 && $level > $last + 1) $rows[] = ['label' => 'Hierarchy warning', 'value' => 'Heading level jumps from H'.$last.' to H'.$level.'.'];
                    $last = $level;
                }
                $summary = $rows === [] ? 'No heading tags were found in the supplied HTML.' : count($rows).' heading and hierarchy finding(s).';
                break;
            case 'image_alt_audit':
                $xpath = $this->xpath($input['html'] ?? '');
                foreach ($xpath->query('//img') ?: [] as $index => $node) {
                    $alt = trim((string) $node->attributes?->getNamedItem('alt')?->nodeValue);
                    $src = trim((string) $node->attributes?->getNamedItem('src')?->nodeValue);
                    $rows[] = ['label' => 'Image '.($index + 1), 'value' => ($alt === '' ? 'Missing alt text' : 'Alt: '.$alt).($src !== '' ? ' · '.$src : '')];
                }
                $summary = $rows === [] ? 'No images were found in the supplied HTML.' : count(array_filter($rows, fn ($r) => str_starts_with($r['value'], 'Missing'))).' image(s) have missing alt text.';
                break;
            case 'link_audit':
                $xpath = $this->xpath($input['html'] ?? '');
                $host = strtolower((string) parse_url((string) ($input['page_url'] ?? ''), PHP_URL_HOST));
                $internal = 0; $external = 0; $invalid = 0;
                foreach ($xpath->query('//a[@href]') ?: [] as $node) {
                    $href = trim((string) $node->attributes?->getNamedItem('href')?->nodeValue);
                    $linkHost = strtolower((string) parse_url($href, PHP_URL_HOST));
                    if ($href === '' || preg_match('/^(javascript|data):/i', $href)) $invalid++;
                    elseif ($linkHost === '' || ($host !== '' && $linkHost === $host)) $internal++;
                    else $external++;
                }
                $rows = [['label' => 'Internal or relative links', 'value' => (string) $internal], ['label' => 'External links', 'value' => (string) $external], ['label' => 'Empty or unsafe schemes', 'value' => (string) $invalid]];
                $summary = 'Counts are based only on the supplied HTML. No links are fetched.';
                break;
            case 'canonical_check':
                $xpath = $this->xpath($input['html'] ?? '');
                foreach ($xpath->query('//link[translate(@rel,"CANONICAL","canonical")="canonical"]') ?: [] as $node) $rows[] = ['label' => 'Canonical URL', 'value' => trim((string) $node->attributes?->getNamedItem('href')?->nodeValue)];
                $summary = count($rows) === 0 ? 'No canonical link was found.' : (count($rows) === 1 ? 'One canonical link found; confirm it points to the preferred public URL.' : 'Multiple canonical links found; keep one authoritative canonical link.');
                break;
            case 'robots_meta_check':
                $xpath = $this->xpath($input['html'] ?? '');
                foreach ($xpath->query('//meta[translate(@name,"ROBOTS","robots")="robots"]') ?: [] as $node) $rows[] = ['label' => 'Robots directive', 'value' => trim((string) $node->attributes?->getNamedItem('content')?->nodeValue)];
                $summary = $rows === [] ? 'No robots meta directive found; server headers and robots.txt are not inspected.' : 'Review the directive against your intended indexation policy.';
                break;
            case 'open_graph_check':
                $rows = $this->metaPropertyRows($input['html'] ?? '', ['og:title', 'og:description', 'og:type', 'og:url', 'og:image']);
                $summary = count($rows).' Open Graph field(s) found in supplied HTML.';
                break;
            case 'twitter_card_check':
                $rows = $this->metaPropertyRows($input['html'] ?? '', ['twitter:card', 'twitter:title', 'twitter:description', 'twitter:image']);
                $summary = count($rows).' Twitter/X card field(s) found in supplied HTML.';
                break;
            case 'jsonld_validator':
                try {
                    $parsed = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
                    $rows = [['label' => 'JSON syntax', 'value' => 'Valid'], ['label' => 'Top-level shape', 'value' => is_array($parsed) ? (array_is_list($parsed) ? 'Array' : 'Object') : gettype($parsed)]];
                    $summary = 'Valid JSON syntax only; this does not verify Schema.org vocabulary or Google rich-result eligibility.';
                } catch (JsonException $exception) {
                    throw new InvalidArgumentException('Invalid JSON: '.$exception->getMessage());
                }
                break;
            case 'sitemap_builder':
                $urls = $this->lines($input['urls'] ?? '');
                if ($urls === [] || count($urls) > 500) throw new InvalidArgumentException('Provide 1–500 absolute page URLs, one per line.');
                $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
                foreach ($urls as $url) {
                    $this->assertAbsoluteHttpUrl($url);
                    $xml[] = '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
                }
                $xml[] = '</urlset>';
                $output = implode("\n", $xml);
                $summary = 'Generated from the URLs you supplied. Check that each page is canonical and indexable before publishing.';
                break;
            case 'robots_builder':
                $rules = ['User-agent: *', 'Allow: /'];
                foreach ($this->lines($text) as $path) {
                    if (! str_starts_with($path, '/') || str_contains($path, "\n") || str_contains($path, '#')) throw new InvalidArgumentException('Disallow entries must be URL paths beginning with /.');
                    $rules[] = 'Disallow: '.$path;
                }
                $sitemap = trim((string) ($input['page_url'] ?? ''));
                if ($sitemap !== '') { $this->assertAbsoluteHttpUrl($sitemap); $rules[] = 'Sitemap: '.$sitemap; }
                $output = implode("\n", $rules);
                $summary = 'Review disallow rules carefully; robots.txt is a crawl hint, not access control.';
                break;
            case 'hreflang_builder':
                foreach ($this->lines($input['urls'] ?? '') as $line) {
                    if (! str_contains($line, '=')) throw new InvalidArgumentException('Use language=absolute-url on each line.');
                    [$lang, $url] = array_map('trim', explode('=', $line, 2));
                    if (! preg_match('/^(?:[a-z]{2,3}(?:-[A-Z]{2})?|x-default)$/i', $lang)) throw new InvalidArgumentException('Use a valid language tag such as en or en-GB.');
                    $this->assertAbsoluteHttpUrl($url);
                    $output .= '<link rel="alternate" hreflang="'.htmlspecialchars($lang, ENT_QUOTES, 'UTF-8').'" href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'."\n";
                }
                if ($output === '') throw new InvalidArgumentException('Provide at least one language=absolute-url pair.');
                $summary = 'Add reciprocal hreflang references across each locale cluster and use self-referencing entries.';
                break;
            case 'redirect_builder':
                foreach ($this->lines($text) as $line) {
                    if (! preg_match('#^(\S+)\s*->\s*(\S+)$#', $line, $match)) throw new InvalidArgumentException('Use /old-path -> /new-path or /old-path -> https://example.com/new.');
                    [$source, $destination] = [$match[1], $match[2]];
                    if (! str_starts_with($source, '/') || str_starts_with($source, '//') || preg_match('/[\r\n#]/', $source)) throw new InvalidArgumentException('Source paths must be local paths beginning with one slash.');
                    if (str_starts_with($destination, '//')) throw new InvalidArgumentException('Protocol-relative redirect targets are not allowed.');
                    if (! str_starts_with($destination, '/')) $this->assertAbsoluteHttpUrl($destination);
                    $output .= 'Redirect 301 '.str_replace(' ', '%20', $source).' '.str_replace(' ', '%20', $destination)."\n";
                }
                if ($output === '') throw new InvalidArgumentException('Provide at least one redirect mapping.');
                $summary = 'Review generated rules in staging before deployment to avoid redirect loops.';
                break;
            case 'utm_builder':
                $url = trim((string) ($input['page_url'] ?? ''));
                $this->assertAbsoluteHttpUrl($url);
                $query = parse_url($url, PHP_URL_QUERY);
                parse_str((string) $query, $params);
                foreach (['utm_source' => $input['keyword'] ?? '', 'utm_medium' => $input['title'] ?? '', 'utm_campaign' => $input['description'] ?? ''] as $key => $value) {
                    $value = trim((string) $value);
                    if ($value !== '') $params[$key] = $value;
                }
                if (! isset($params['utm_source'])) throw new InvalidArgumentException('Enter a source in Keyword (for example: newsletter).');
                $output = $this->urlWithoutQuery($url).'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                $rows = [['label' => 'Source', 'value' => (string) ($params['utm_source'] ?? '')], ['label' => 'Medium', 'value' => (string) ($params['utm_medium'] ?? '')], ['label' => 'Campaign', 'value' => (string) ($params['utm_campaign'] ?? '')]];
                $summary = 'Use consistent lowercase campaign naming and avoid tagging internal links.';
                break;
        }

        return ['tool' => $title, 'summary' => $summary, 'output' => $output, 'rows' => $rows];
    }

    private function xpath(string $html): DOMXPath
    {
        if (strlen($html) > 50000) throw new InvalidArgumentException('HTML input must be 50 KB or less.');
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /** @return array<int,array{label:string,value:string}> */
    private function metaPropertyRows(string $html, array $properties): array
    {
        $xpath = $this->xpath($html);
        $rows = [];
        foreach ($properties as $property) {
            $query = '//meta[@property="'.$property.'" or @name="'.$property.'"]';
            foreach ($xpath->query($query) ?: [] as $node) $rows[] = ['label' => $property, 'value' => trim((string) $node->attributes?->getNamedItem('content')?->nodeValue)];
        }

        return $rows;
    }

    private function estimateSyllables(string $text): int
    {
        $words = preg_split('/[^\pL]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sum = 0;
        foreach ($words as $word) {
            $groups = preg_match_all('/[aeiouy]+/i', $word) ?: 0;
            if (mb_strlen($word) > 2 && str_ends_with($word, 'e')) $groups--;
            $sum += max(1, $groups);
        }

        return $sum;
    }

    /** @return array<int,string> */
    private function lines(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value) ?: []), static fn ($line) => $line !== ''));
    }

    private function assertAbsoluteHttpUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\r\n\t<>"\']/', $url)) {
            throw new InvalidArgumentException('Enter a valid absolute HTTP or HTTPS URL without embedded credentials.');
        }
    }

    private function urlWithoutQuery(string $url): string
    {
        $parts = parse_url($url);
        $base = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        if (isset($parts['port'])) $base .= ':'.$parts['port'];
        $base .= $parts['path'] ?? '/';

        return $base;
    }
}
