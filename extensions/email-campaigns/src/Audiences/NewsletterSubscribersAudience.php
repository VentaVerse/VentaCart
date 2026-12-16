<?php

namespace Extensions\EmailCampaigns\Audiences;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

class NewsletterSubscribersAudience implements Audience
{
    public function query(array $params): Builder
    {
        // The one choice that asks whether the customer wants the newsletter.
        return Customer::query()->where('newsletter', true);
    }

    public function label(): string
    {
        return 'All newsletter subscribers';
    }
}
