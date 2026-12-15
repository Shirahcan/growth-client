<?php

namespace Shirahcan\GrowthClient\Delivery;

use RuntimeException;

/** Resolves the product's {@see MailHoldAdapter}: a container binding first, then `growth-client.mail_hold`. */
final class MailHold
{
    public static function adapter(): ?MailHoldAdapter
    {
        if (app()->bound(MailHoldAdapter::class)) {
            return app(MailHoldAdapter::class);
        }
        $class = config('growth-client.mail_hold');
        if (! is_string($class) || $class === '') {
            return null;
        }
        $adapter = app($class);
        if (! $adapter instanceof MailHoldAdapter) {
            throw new RuntimeException("growth-client.mail_hold [{$class}] does not implement MailHoldAdapter.");
        }

        return $adapter;
    }
}
