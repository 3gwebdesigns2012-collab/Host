<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace App\Support;

/**
 * Builds magazine-style CMS page bodies: standfirst lead, an image inside the
 * content, sectioned prose, a pull quote, a confirmation checklist and a
 * closing call to action. Every page supplies its own unique fragments so no
 * two seeded pages share body copy.
 */
class MagazinePageContent
{
    /**
     * @param  array{
     *     lead: string,
     *     body_a: string,
     *     quote: string,
     *     body_b: string,
     *     bullets: list<string>,
     *     close: string,
     *     image: string,
     *     alt: string,
     * }  $fragment
     */
    public static function build(string $title, string $categoryLabel, array $fragment): string
    {
        $lead = trim($fragment['lead']);
        $bodyA = trim($fragment['body_a']);
        $quote = trim($fragment['quote']);
        $bodyB = trim($fragment['body_b']);
        $close = trim($fragment['close']);
        $image = $fragment['image'];
        $alt = trim($fragment['alt']) !== '' ? trim($fragment['alt']) : $title;
        $bullets = array_values(array_filter(array_map('trim', $fragment['bullets'] ?? [])));

        $listHtml = '';
        foreach ($bullets as $bullet) {
            $listHtml .= '<li>'.e($bullet).'</li>';
        }

        $figCaption = e($categoryLabel.' · '.$title);

        return '<p class="text-lg leading-8 text-slate-600">'.$lead.'</p>'
            .'<figure class="my-8 not-prose">'
                .'<img src="'.e($image).'" alt="'.e($alt).'" loading="lazy" class="w-full h-auto max-h-[420px] object-cover rounded-xl border border-slate-200 shadow-sm">'
                .'<figcaption class="mt-2 text-xs text-slate-400">'.$figCaption.'</figcaption>'
            .'</figure>'
            .'<h2>The practical picture</h2>'
            .'<p>'.$bodyA.'</p>'
            .'<blockquote class="my-6 border-l-4 border-emerald-500 bg-emerald-50/60 px-5 py-4 text-slate-700 italic rounded-r-xl">'.$quote.'</blockquote>'
            .'<h2>How teams make it work</h2>'
            .'<p>'.$bodyB.'</p>'
            .'<h3>What to confirm before you start</h3>'
            .'<ul class="list-disc pl-6 space-y-1.5 text-slate-600">'.$listHtml.'</ul>'
            .'<h2>Moving forward</h2>'
            .'<p>'.$close.' <a href="/contact" class="font-semibold text-emerald-700 underline hover:text-emerald-800">Talk to the Remitova team</a> to scope the work.</p>';
    }

    /**
     * Word count of the plain text of a built page body.
     */
    public static function wordCount(string $html): int
    {
        return str_word_count(strip_tags($html));
    }
}
