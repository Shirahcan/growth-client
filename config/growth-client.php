<?php

return [

    /*
    | Loopback, always: growth-service has no public surface. Visitors reach published content through
    | this product's own server-side proxy, which calls this URL.
    */
    'base_url' => env('GROWTH_SERVICE_URL', 'http://127.0.0.1:8011'),

    /*
    | Issued BY the service (`php artisan growth:issue-key <product>`): the callee owns the key, so it can
    | revoke it. The product is derived from this key on the service and never from anything we send.
    */
    'trust_key' => env('GROWTH_SERVICE_TRUST_KEY', ''),

    /*
    | The ESTATE key (`growth:issue-key <product> --admin`): may act for any product with ?as_product=.
    | Only the shirah.co portal holds one. A product leaves this empty, and the proxy then refuses
    | ?as_product= itself, plainly, without calling the service.
    */
    'estate_key' => env('GROWTH_SERVICE_ADMIN_KEY', ''),

    /* A backstop against a hung socket. Growth calls are database reads and writes, not AI. */
    'timeout' => (int) env('GROWTH_SERVICE_TIMEOUT', 10),

    /*
    | The product's own public web address, which every Growth picture's address starts with
    | ({origin}/media/{id}.{ext}, forwarded by the product to documents-service). Written into posts and sent
    | newsletters, so it must be the product's real public origin. Empty: the product falls back to its own
    | frontend URL (Portify: app.frontend_url).
    */
    'media_origin' => env('GROWTH_MEDIA_ORIGIN', ''),

    /*
    | The secret growth-service signs this product's callbacks with (base64, printed once by the
    | service). Empty = the receiver refuses everything: the signature is its whole defence.
    */
    'callback_secret' => env('GROWTH_SERVICE_CALLBACK_SECRET', ''),

    /*
    | Who is acting, from THIS product's session (F1 rule 7). An invokable class implementing
    | Laravel\GrowthActorResolver; null = the signed-in user's id and email.
    */
    'actor' => null,

    /*
    | This product's official figures, for Radar and post facts (G3c): a class implementing
    | Facts\FactsAdapter. Null = the signed facts route answers "not available".
    */
    'facts' => null,

    /*
    | What only this product knows that Growth plans from (G3d3): a class implementing
    | Plan\PlanSourcesAdapter. Null = the signed plan-sources route answers "not available".
    */
    'plan_sources' => null,

    /*
    | Who may be named as a post's reviewer (B3): a class implementing Reviewers\ReviewersAdapter. Only
    | licensed people who opted in; the product fails closed. Null = the signed reviewers route answers
    | "not available".
    */
    'reviewers' => null,

    /*
    | Where a published post marked "add to knowledge" becomes something the product's assistant answers from
    | (S4a): a class implementing Knowledge\KnowledgeSinkAdapter. Null = the signed knowledge routes answer
    | "not available".
    */
    'knowledge_sink' => null,

    /*
    | Drops the product's cached public pages when what readers see changes (S4a): a class implementing
    | Pages\RevalidateAdapter. Null = the signed revalidate route answers "not available".
    */
    'revalidate' => null,

    /*
    | The product's test-mail hold: a class implementing Delivery\MailHoldAdapter. While it names a hold, every request
    | carries it and growth-service hands that work's emails back (signed `held-mail` webhook) instead of sending them.
    | Null = growth-service's mail is never held.
    */
    'mail_hold' => null,

    /*
    | Extra ADVISORY readiness checks this product adds to a post (S4): a class implementing
    | Posts\PostChecksAdapter. Never a lock (the service forces required = false); null = no product checks.
    */
    'post_checks' => null,

    /*
    |--------------------------------------------------------------------------
    | People groups (G4d1)
    |--------------------------------------------------------------------------
    | This product's own people as groups an admin can pick: a class implementing
    | Segments\PlatformSegmentsAdapter. Null = the signed segments routes answer "not available".
    */

    'segments' => null,

    /*
    | G5c3a: how many of this product's own users an announcement reaches: a class implementing
    | Segments\AnnouncementReachAdapter. Null = the signed reach route answers "not available".
    */

    'announcement_reach' => null,

    /*
    | Who an announcement's email goes to, a page at a time: a class implementing
    | Segments\AnnouncementRecipientsAdapter (resolved as the reach is, leaving out anyone whose own preferences refuse
    | it). Null = the signed recipients route answers "not available" and the service sends no announcement email.
    */
    'announcement_recipients' => null,

    /*
    | G6a2: when each address last became this product's customer: a class implementing
    | Conversions\ConversionsAdapter. Null = the signed conversions route answers "not available".
    */

    'conversions' => null,

];
