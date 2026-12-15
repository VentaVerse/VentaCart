<?php

namespace Extensions\EmailCampaigns\Audiences;

use Illuminate\Database\Eloquent\Builder;

/**
 * Who an email goes to. A resolver returns a query, never a collection, so
 * the send can count it cheaply and walk it in id order. Only the newsletter
 * subscribers choice looks at the newsletter answer; CampaignRecipients adds
 * the rules every choice shares.
 */
interface Audience
{
    /** @param array<string, mixed> $params */
    public function query(array $params): Builder;

    public function label(): string;
}
