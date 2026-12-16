<?php

namespace Extensions\EmailCampaigns\Services;

use Extensions\EmailCampaigns\Audiences\AudienceRegistry;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who an email actually reaches. Only the newsletter subscribers choice asks
 * whether a customer wants the newsletter: "All customers" is every customer,
 * because it carries announcements a customer must get whatever they chose
 * about marketing, and a group, hand-picked customers or buyers of a product
 * are named on purpose. Every choice skips disabled accounts and accounts
 * with no address, which cannot be mailed.
 */
class CampaignRecipients
{
    public static function for(EmailCampaign $campaign): Builder
    {
        return AudienceRegistry::for($campaign->audience_type)
            ->query($campaign->audience_params ?? [])
            ->where('enabled', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('id');
    }

    /** How many people the email goes to. */
    public static function count(EmailCampaign $campaign): int
    {
        return self::for($campaign)->count();
    }
}
