<?php

namespace Shirahcan\GrowthClient\Segments;

use Shirahcan\GrowthClient\Facts\FactsUnavailable;

/**
 * WHO an announcement's email goes to (Portify owner 2026-12-17: the shared Growth service sends an announcement's
 * email, the same for every product). An announcement is for the product's own USERS, so only the product can name
 * them; the kit serves it, signed, at `POST {webhookRoute}/announcements/recipients`, a page at a time.
 *
 * ⚠ The product leaves out anyone whose own preferences refuse this kind of email, and anyone it must not mail (a
 * closed account, a bounced address). Same target shape as {@see AnnouncementReachAdapter}, and it must resolve the
 * target the SAME way, so the reach the admin saw and the people emailed agree. A separate contract (never a method
 * added to the reach interface) so a product that has not built it yet is never broken by a kit update. Unbound = the
 * service sends no email and says why.
 */
interface AnnouncementRecipientsAdapter
{
    /**
     * @param  array{mode: string, include: list<array<string, string>>, exclude: list<array<string, string>>}  $target
     * @return array{people: list<array{email: string, name: string}>, more: bool}
     *
     * @throws FactsUnavailable
     */
    public function recipients(array $target, int $page, int $perPage): array;
}
