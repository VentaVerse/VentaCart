<?php

namespace Tests\Feature\Admin\Permissions\Fixtures;

/** A controller of the loyalty fixture package, in that package's own namespace. */
class LoyaltyPointsController
{
    public function index(): string
    {
        return 'points';
    }

    public function store(): string
    {
        return 'saved';
    }
}
