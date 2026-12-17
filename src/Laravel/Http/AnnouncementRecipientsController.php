<?php

namespace Shirahcan\GrowthClient\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Shirahcan\GrowthClient\Facts\FactsUnavailable;
use Shirahcan\GrowthClient\Laravel\Http\Concerns\ReadsAnnouncementTarget;
use Shirahcan\GrowthClient\Laravel\Http\Concerns\VerifiesServiceRead;
use Shirahcan\GrowthClient\Segments\AnnouncementRecipientsAdapter;

/**
 * Answers growth-service's signed "who does this announcement's email go to?" (Portify 2026-12-17), a page at a time,
 * from the product's AnnouncementRecipientsAdapter: 200 `{data: {people: [{email, name}], more}}`, 401, 422,
 * 503 not_available, or 500. Only addresses that look like email come back; the product decides who is in it.
 */
class AnnouncementRecipientsController extends Controller
{
    use ReadsAnnouncementTarget;
    use VerifiesServiceRead;

    public const PER_PAGE_MAX = 500;

    public function __invoke(Request $request): JsonResponse
    {
        if ($refused = $this->refuseUnsigned($request, 'announcement recipients')) {
            return $refused;
        }
        $body = json_decode($request->getContent(), true);
        $clean = $this->cleanTarget(is_array($body) ? ($body['target'] ?? null) : null);
        if (is_string($clean)) {
            return $this->invalid($clean);
        }
        $page = (int) ($body['page'] ?? 1);
        $perPage = (int) ($body['per_page'] ?? 200);
        if ($page < 1 || $perPage < 1 || $perPage > self::PER_PAGE_MAX) {
            return $this->invalid('page is 1 or more, per_page 1 to '.self::PER_PAGE_MAX);
        }

        try {
            $adapter = $this->adapterFor(AnnouncementRecipientsAdapter::class, 'growth-client.announcement_recipients');
            if ($adapter === null) {
                return $this->notAvailable('This product does not say who its announcement emails go to.');
            }
            $out = $adapter->recipients($clean, $page, $perPage);
        } catch (FactsUnavailable $e) {
            return $this->notAvailable($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'server_error', 'message' => 'The product could not say who this announcement emails.'], 500);
        }

        $people = [];
        foreach ((array) ($out['people'] ?? []) as $p) {
            $email = is_array($p) ? trim((string) ($p['email'] ?? '')) : '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $people[] = ['email' => $email, 'name' => mb_substr(trim((string) ($p['name'] ?? '')), 0, 120)];
            }
        }

        return response()->json(['success' => true, 'data' => ['people' => $people, 'more' => (bool) ($out['more'] ?? false)]]);
    }

    private function invalid(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }
}
