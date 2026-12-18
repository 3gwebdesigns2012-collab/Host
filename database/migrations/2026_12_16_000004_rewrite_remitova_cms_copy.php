<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $pages = [
            'about-us' => [
                'title' => 'About Remitova',
                'subtitle' => 'A connected digital services and operations partner.',
                'content' => '<p>Remitova helps organizations plan, build, secure and grow digital products and operations with clear scope and expert delivery.</p>',
                'meta_title' => 'About Remitova',
                'meta_description' => 'Learn about Remitova and our digital services, infrastructure and operations expertise.',
            ],
            'our-story' => [
                'title' => 'Our Story',
                'subtitle' => 'Practical technology, delivered with clarity.',
                'content' => '<p>We bring experienced specialists and useful digital tools together to help organizations move from ideas to reliable outcomes.</p>',
                'meta_title' => 'Our Story | Remitova',
                'meta_description' => 'Discover the approach behind Remitova.',
            ],
            'team' => [
                'title' => 'Leadership & Team',
                'subtitle' => 'A multidisciplinary team for your digital journey.',
                'content' => '<p>Our team brings together software, infrastructure, security, design and business operations expertise.</p>',
                'meta_title' => 'Our Team | Remitova',
                'meta_description' => 'Meet the people and expertise behind Remitova.',
            ],
            'mission-vision' => [
                'title' => 'Mission, Vision & Core Values',
                'subtitle' => 'Make technology work clearly, securely and sustainably.',
                'content' => '<h3>Our Mission</h3><p>To make expert digital services and reliable infrastructure accessible to ambitious organizations.</p><h3>Our Vision</h3><p>A connected digital economy where every organization can build, operate and grow with confidence.</p>',
                'meta_title' => 'Mission & Vision | Remitova',
                'meta_description' => 'Read Remitova’s mission, vision and values.',
            ],
            'terms-of-service' => [
                'title' => 'Terms of Service',
                'subtitle' => 'Terms for using Remitova services and platform features.',
                'content' => '<p>Service scope, timing, availability and final pricing are confirmed in a written proposal or order. Domain search results are indicative and do not reserve or register a domain.</p>',
                'meta_title' => 'Terms of Service | Remitova',
                'meta_description' => 'Terms governing use of Remitova services and platform features.',
            ],
        ];

        foreach ($pages as $key => $values) {
            DB::table('cms_pages')->where('page_key', $key)->update($values + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The previous automotive copy cannot be restored safely; this conversion is intentionally irreversible.
    }
};
