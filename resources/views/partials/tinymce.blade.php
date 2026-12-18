{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
{{-- TinyMCE 6.8.3 Community Edition (MIT / GPL Free-Forever — NO API Key, NO Subscription, NO Tiny Cloud Branding) --}}
@once
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof tinymce === 'undefined') return;
        tinymce.init({
            selector: 'textarea.tinymce-editor',
            license_key: 'gpl',
            menubar: 'file edit view insert format tools table',
            promotion: false,
            branding: false,
            plugins: 'advlist autolink lists link image charmap preview anchor searchreplace visualblocks code fullscreen insertdatetime media table wordcount help autoresize',
            toolbar: 'undo redo | blocks fontsize | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image table | removeformat code fullscreen',
            min_height: 160,
            max_height: 640,
            content_style: 'body { font-family: "Plus Jakarta Sans", Inter, system-ui, sans-serif; font-size: 14px; line-height: 1.65; color: #1e293b; padding: 8px; }',
            relative_urls: false,
            remove_script_host: true,
            setup: function (editor) {
                editor.on('change keyup', function () {
                    editor.save();
                    if (editor.targetEl) {
                        editor.targetEl.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
            }
        });
    });
</script>
@endpush
@endonce
