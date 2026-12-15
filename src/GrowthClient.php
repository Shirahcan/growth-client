<?php

namespace Shirahcan\GrowthClient;

use Shirahcan\GrowthClient\Exceptions\GrowthServiceException;

/**
 * What a product may ask growth-service. Typed calls are added slice by slice (G3 Plan/Radar, G4
 * audience, G5 campaigns, G6 results, G7 content); each lands here, in {@see GrowthServiceClient} and
 * in {@see Testing\FakeGrowth} in the same change, so a product's tests fail the way production would.
 *
 * ⚠ IT OWNS NO GROWTH DATA. No local cache of subscribers, consent or posts "for outages": a product
 * that kept one would be a second store, which is the drift the shared service exists to end. When
 * the service is down the call throws {@see Exceptions\GrowthServiceUnavailable}.
 *
 * Every method throws {@see GrowthServiceException} (or a subclass) on refusal or failure.
 */
interface GrowthClient
{
    /**
     * The product the SERVICE resolved from this product's key, and the acting product when the estate
     * key used {@see asProduct()}. Used by deploy checks and by a product to prove it is itself.
     *
     * @return array{product: string, acting_product: ?string}
     */
    public function whoami(): array;

    /**
     * Add a picture to the product's Growth picture library (public images plan, P3): the file is read from THIS
     * server (a browser never sends a file through the proxy), stored in documents-service's public picture store, and
     * given an address on `$origin` (the product's own domain). `$actor` is who added it (the product's session).
     * `$sourceUrl` names the old address a backfill copied it from, so a re-run copies nothing twice.
     *
     * @param  array{ref: string, name: string}  $actor
     * @return array{media: array<string, mixed>, quota: array<string, int>}
     *
     * @throws Exceptions\GrowthRequestRejected with the sentence the person reads (not a picture, library full)
     */
    public function uploadMedia(string $path, string $name, string $origin, array $actor, ?string $alt = null, ?string $sourceUrl = null): array;

    /**
     * The PDF a landing page offers (G7b2): sent from the product's server, kept in documents-service's public file
     * store, given an address on `$origin` (`{origin}/files/{id}.pdf`). Only a PDF is taken.
     *
     * @param  array{ref: string, name: string}  $actor
     * @return array{page: array<string, mixed>}
     *
     * @throws Exceptions\GrowthRequestRejected with the sentence the person reads (not a PDF, too large, infected)
     */
    public function uploadLandingFile(string $pageUuid, string $path, string $name, string $origin, array $actor): array;

    /**
     * A client that acts for another product with `?as_product=` (F1 rule 3). Only the estate key may;
     * a product key gets a {@see GrowthServiceException} with code `forbidden`. Returns a NEW client:
     * the original keeps acting for its own product.
     */
    public function asProduct(string $product): static;

    /**
     * The month's plan ideas (G3a), as growth-service's Plan answers it: `{month, plan_due, accepted,
     * ideas: [{uuid, title, audience, formats, why, status, skip_reason, planned_for, post_uuid}]}`.
     * Reads only: every plan write goes through the proxy, which records the actor.
     *
     * @param  string|null  $month  "YYYY-MM"; null = this month
     * @return array<string, mixed>
     */
    public function planIdeas(?string $month = null): array;

    /** @return array{signals: list<array<string, mixed>>} the open radar signals */
    public function planRadar(): array;

    /** @return array{sources: list<array<string, mixed>>} the product's watched sources */
    public function watchedSources(): array;

    /** Views the product counted (G6a1): visitor hashes it made, never an IP. @return array{received: int, added: int} */
    public function recordViews(array $events): array;

    /**
     * What visitors did on a page (2026-12-16): `read` (an engaged read), `cta`, `share` (target = the channel),
     * `outbound` (target = the host). Visitor hashes the product made, never an IP. @return array{received: int, added: int}
     */
    public function recordEngagement(array $events): array;

    /** The Results tab's numbers for a period (30d, month, quarter). @return array<string, mixed> */
    public function results(string $period = '30d'): array;

    /** @param list<string> $slugs  @return array<string, array{readers: int, subscribers: int}> */
    public function resultsForPosts(array $slugs): array;

    /** @param list<string> $aiHosts  @param array{ref: string, name?: string} $actor */
    public function putResultsSettings(array $aiHosts, array $actor): array;

    /**
     * A product's test round cleaning up (growth-service 2026-12-15): removes what these TEST people made (posts, draft
     * campaigns, templates, pictures, landing pages). Only ever by maker; the product decides who is test data.
     *
     * @param  list<string>  $actors  `user:<id>`, 1 to 50
     * @param  list<string>  $emails  the test people's own addresses (a subscriber on one is theirs), up to 200
     * @return array<string, int> removed, by kind (posts, campaigns, templates, templates_retired, pictures,
     *                            landing_pages, lists, segments, welcome_series, imports, subscribers)
     */
    public function purgeTestData(array $actors, array $emails = []): array;
}
