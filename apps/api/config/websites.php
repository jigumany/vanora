<?php

return [
    // Explicit exact-host mappings for non-production previews only. Example:
    // WEBSITE_PREVIEW_HOSTS='{"mva.localhost":"01J..."}'
    'preview_hosts' => json_decode((string) env('WEBSITE_PREVIEW_HOSTS', '{}'), true) ?: [],
    'production_publication_enabled' => (bool) env('WEBSITE_PRODUCTION_PUBLICATION_ENABLED', false),
    'production_review_publication_enabled' => (bool) env('WEBSITE_PRODUCTION_REVIEW_PUBLICATION_ENABLED', false),
];
