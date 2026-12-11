<?php

namespace Tests;

use App\Models\SubscriptionCode;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Un ID de suscripción sin usar, como el que genera el administrador de Lapicera (fase 7). */
    protected function subscriptionCode(int $months = 1): string
    {
        return SubscriptionCode::issue($months)->code;
    }
}
