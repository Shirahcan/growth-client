<?php

namespace Shirahcan\GrowthClient\Laravel\Http\Concerns;

/**
 * An announcement's target as the service sends it, checked one way for every signed announcement call (reach, and the
 * recipients its email goes to), so the count and the people can never be read differently.
 */
trait ReadsAnnouncementTarget
{
    public const MAX_PICKS = 500;

    /**
     * @param  mixed  $target  the request's `target`
     * @return array{mode: string, include: list<array<string, string>>, exclude: list<array<string, string>>}|string the clean target, or why it was refused
     */
    protected function cleanTarget(mixed $target): array|string
    {
        $mode = is_array($target) ? ($target['mode'] ?? null) : null;
        if (! is_array($target) || ! in_array($mode, ['all', 'specific'], true)) {
            return 'target.mode must be all or specific';
        }
        $clean = ['mode' => $mode, 'include' => [], 'exclude' => []];
        foreach (['include', 'exclude'] as $side) {
            $picks = $target[$side] ?? [];
            if (! is_array($picks) || ! array_is_list($picks) || count($picks) > self::MAX_PICKS) {
                return "target.{$side} must be a list of at most ".self::MAX_PICKS.' picks';
            }
            foreach ($picks as $p) {
                $type = is_array($p) ? ($p['type'] ?? null) : null;
                if ($type === 'segment' && is_string($p['segment'] ?? null)) {
                    $clean[$side][] = ['type' => 'segment', 'segment' => $p['segment']];
                } elseif ($type === 'user' && is_string($p['user_type'] ?? null) && is_scalar($p['user_id'] ?? null)) {
                    $clean[$side][] = ['type' => 'user', 'user_type' => $p['user_type'], 'user_id' => (string) $p['user_id']];
                } else {
                    return 'each pick is a segment or a user';
                }
            }
        }

        return $clean;
    }
}
