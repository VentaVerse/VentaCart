<?php

namespace Extensions\EmailCampaigns\Audiences;

use InvalidArgumentException;

class AudienceRegistry
{
    /** @var array<string, class-string<Audience>> in the order the To choice lists them */
    private const TYPES = [
        'subscribers' => NewsletterSubscribersAudience::class,
        'all' => AllCustomersAudience::class,
        'group' => CustomerGroupAudience::class,
        'selected' => SelectedCustomersAudience::class,
        'products' => ProductsAudience::class,
    ];

    public static function for(string $type): Audience
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException("Unknown audience type [{$type}].");
        }

        return app(self::TYPES[$type]);
    }

    /** @return array<string, string> type => label, for the To choice */
    public static function all(): array
    {
        $out = [];
        foreach (self::TYPES as $type => $class) {
            $out[$type] = app($class)->label();
        }

        return $out;
    }
}
