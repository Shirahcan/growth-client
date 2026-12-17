<?php

namespace Shirahcan\GrowthClient\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Shirahcan\GrowthClient\Facts\FactsUnavailable;
use Shirahcan\GrowthClient\Laravel\Http\Concerns\ReadsAnnouncementTarget;
use Shirahcan\GrowthClient\Laravel\Http\Concerns\VerifiesServiceRead;
use Shirahcan\GrowthClient\Segments\AnnouncementReachAdapter;

/**
 * Answers growth-service's signed "how many of your users would this announcement reach?" (G5c3a) from the product's
 * AnnouncementReachAdapter: 200 `{data: {count}}`, 401, 422, 503 not_available, or 500.
 */
class AnnouncementReachController extends Controller
{
    use ReadsAnnouncementTarget;
    use VerifiesServiceRead;

    public function __invoke(Request $request): JsonResponse
    {
        if ($refused = $this->refuseUnsigned($request, 'announcement reach')) {
            return $refused;
        }
        $body = json_decode($request->getContent(), true);
        $clean = $this->cleanTarget(is_array($body) ? ($body['target'] ?? null) : null);
        if (is_string($clean)) {
            return $this->invalid($clean);
        }

        try {
            $adapter = $this->adapterFor(AnnouncementReachAdapter::class, 'growth-client.announcement_reach');
            if ($adapter === null) {
                return $this->notAvailable('This product does not count who its announcements reach.');
            }
            $count = $adapter->count($clean);
        } catch (FactsUnavailable $e) {
            return $this->notAvailable($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'server_error', 'message' => 'The product could not count who this announcement reaches.'], 500);
        }

        return response()->json(['success' => true, 'data' => ['count' => max(0, $count)]]);
    }

    private function invalid(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }
}
