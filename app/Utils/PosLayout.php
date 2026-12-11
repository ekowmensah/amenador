<?php

namespace App\Utils;

class PosLayout
{
    public static function resolve($business, $location = null): string
    {
        $layouts = config('pos_layouts');
        $override = $location->pos_layout ?? null;
        if ($override && isset($layouts[$override])) {
            return $override;
        }
        $default = $business->common_settings['pos_layout'] ?? 'restaurant';
        return isset($layouts[$default]) ? $default : 'restaurant';
    }
}
