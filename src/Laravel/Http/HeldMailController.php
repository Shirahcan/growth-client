<?php

namespace Shirahcan\GrowthClient\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Shirahcan\GrowthClient\Delivery\MailHold;
use Shirahcan\GrowthClient\Laravel\Http\Concerns\VerifiesServiceRead;
use Throwable;

/**
 * An email growth-service HELD for the product's test work instead of sending it ({@see \Shirahcan\GrowthClient\Delivery\MailHoldAdapter}).
 * Signed like every service read; the adapter then checks the hold is one it signed.
 */
class HeldMailController extends Controller
{
    use VerifiesServiceRead;

    public function __invoke(Request $request): JsonResponse
    {
        if ($refused = $this->refuseUnsigned($request, 'held mail')) {
            return $refused;
        }
        $body = json_decode($request->getContent(), true);
        $body = is_array($body) ? $body : [];
        $hold = is_string($body['hold'] ?? null) ? $body['hold'] : '';
        $to = is_string($body['to'] ?? null) ? trim($body['to']) : '';
        if ($hold === '' || strlen($hold) > 255 || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'hold and a valid to address are required'], 422);
        }
        $adapter = MailHold::adapter();
        if ($adapter === null) {
            return $this->notAvailable('This product does not hold test mail.');
        }
        try {
            $adapter->file($hold, [
                'to' => $to,
                'subject' => mb_substr((string) ($body['subject'] ?? ''), 0, 500),
                'html' => (string) ($body['html'] ?? ''),
                'text' => (string) ($body['text'] ?? ''),
                'from' => (string) ($body['from'] ?? ''),
                'kind' => mb_substr((string) ($body['kind'] ?? 'growth'), 0, 60),
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'The product refused this held email.'], 422);
        }

        return response()->json(['success' => true, 'data' => ['filed' => true]]);
    }
}
