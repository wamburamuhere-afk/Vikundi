<?php
/**
 * GET /api/v1/features — which optional features this group has switched on.
 *
 *   { "features": { "loans": false, "shares": false, "dividends": false } }
 *
 * Set per group by BJP from the super-admin panel (includes/features.php). The
 * app hides a feature's screens and menu items when it is false; the server
 * refuses its pages and endpoints for that group anyway. A group with nothing
 * stored has every feature on. The same object is in GET /auth/me as
 * `features`.
 *
 * Any signed-in user.
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/features.php';

vk_api_cors();
vk_api_require_method(['GET']);

vk_api_require_auth();

vk_api_ok([
    'features' => vk_features_current(),
]);
