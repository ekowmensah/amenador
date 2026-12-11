<?php

namespace Tests\Unit;

use App\Utils\PosLayout;
use Tests\TestCase;

class PosLayoutTest extends TestCase
{
    public function test_location_override_and_business_fallback(): void
    {
        $business = (object) ['common_settings' => ['pos_layout' => 'general']];
        $this->assertSame('pharmacy', PosLayout::resolve($business, (object) ['pos_layout' => 'pharmacy']));
        $this->assertSame('general', PosLayout::resolve($business, (object) ['pos_layout' => null]));
        $this->assertSame('general', PosLayout::resolve($business, (object) ['pos_layout' => 'invalid']));
        $this->assertSame('restaurant', PosLayout::resolve((object) ['common_settings' => ['pos_layout' => 'invalid']]));
    }
}
