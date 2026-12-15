<?php

namespace Shirahcan\GrowthClient\Delivery;

/**
 * The product's test-mail hold (Portify owner 2026-12-15: "only emails originating from the active/current walk are
 * held"). growth-service sends with each product's own mail account, so the product's own mail capture never sees its
 * mail. While the product is doing test work it says so with an opaque, product-signed hold reference: every request
 * the client sends carries it (`X-Growth-Mail-Hold`), growth-service keeps it on what that request made (a campaign
 * sent, a subscriber joined), and every email that work causes is handed back here instead of being delivered.
 *
 * Configure with `growth-client.mail_hold` (a class implementing this). Null = never held.
 */
interface MailHoldAdapter
{
    public const HEADER = 'X-Growth-Mail-Hold';

    /** The hold for the work happening now, or null when nothing is being held. At most 255 characters. */
    public function current(): ?string;

    /**
     * An email growth-service held for `$hold`. The adapter verifies the hold is its own (it signed it) and files it
     * where the tester reads it. Throw to refuse.
     *
     * @param  array{to: string, subject: string, html: string, text: string, from: string, kind: string}  $email
     */
    public function file(string $hold, array $email): void;
}
