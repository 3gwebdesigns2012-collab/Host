{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
{{-- Shared Fonts, Tailwind Theme Tokens & Core Responsive Stylesheet (Public + Admin + Client + Partner Portals) --}}
<link rel="dns-prefetch" href="//fonts.googleapis.com">
<link rel="dns-prefetch" href="//fonts.gstatic.com">
<link rel="dns-prefetch" href="//cdn.tailwindcss.com">
<link rel="dns-prefetch" href="//cdn.jsdelivr.net">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<!-- Zero-Node.js Pure Tailwind + Alpine.js + Unified Brand Theme -->
<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    brand: {
                        navy: '#0b1325',
                        dark: '#0f172a',
                        blue: '#1e3a8a',
                        red: '#e11d48',
                        crimson: '#dc2626',
                        green: '#15803d',
                        yellow: '#facc15'
                    }
                },
                fontFamily: {
                    sans: ['"Plus Jakarta Sans"', 'Inter', 'system-ui', 'sans-serif'],
                }
            }
        }
    }
</script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/ultimate-responsive.css?v={{ @filemtime(public_path('css/ultimate-responsive.css')) ?: '20261205' }}">
<style>
    [x-cloak] { display: none !important; }
    html, body { font-family: 'Plus Jakarta Sans', Inter, system-ui, -apple-system, sans-serif; }
    .kenya-gradient-border {
        background: linear-gradient(90deg, #000000 0%, #000000 25%, #ffffff 25%, #ffffff 28%, #bb0000 28%, #bb0000 52%, #ffffff 52%, #ffffff 55%, #006600 55%, #006600 80%, #000000 80%, #000000 100%);
    }
    /* Crisp paragraph, list & heading rhythm for project and service descriptions (Tailwind CDN omits typography plugin) */
    .kad-rich-description { line-height: 1.75; color: #334155; word-break: break-word; }
    .kad-rich-description p { margin-bottom: 0.9rem; }
    .kad-rich-description p:last-child { margin-bottom: 0; }
    .kad-rich-description h3, .kad-rich-description h4 {
        font-weight: 800; color: #0b1325; font-size: 0.92rem;
        margin-top: 1.15rem; margin-bottom: 0.45rem; letter-spacing: -0.01em;
    }
    .kad-rich-description h3:first-child, .kad-rich-description h4:first-child { margin-top: 0; }
    .kad-rich-description ul { list-style-type: disc; padding-left: 1.35rem; margin-bottom: 0.9rem; }
    .kad-rich-description ol { list-style-type: decimal; padding-left: 1.35rem; margin-bottom: 0.9rem; }
    .kad-rich-description ul:last-child, .kad-rich-description ol:last-child { margin-bottom: 0; }
    .kad-rich-description li { margin-bottom: 0.3rem; line-height: 1.65; }
    .kad-rich-description blockquote {
        border-left: 3px solid #dc2626; padding: 0.25rem 0 0.25rem 0.9rem;
        margin: 0.9rem 0; color: #475569; font-style: italic;
    }
    .kad-rich-description strong, .kad-rich-description b { font-weight: 700; color: #0f172a; }
    .kad-rich-description a { color: #1d4ed8; text-decoration: underline; }
</style>
