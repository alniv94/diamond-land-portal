<?php

use OwenIt\Auditing\Models\Audit;
use OwenIt\Auditing\Resolvers\IpAddressResolver;
use OwenIt\Auditing\Resolvers\UrlResolver;
use OwenIt\Auditing\Resolvers\UserAgentResolver;
use OwenIt\Auditing\Resolvers\UserResolver;

return [
    'enabled' => true, 'implementation' => Audit::class,
    'user' => ['morph_prefix' => 'user', 'guards' => ['owner'], 'resolver' => UserResolver::class],
    'resolvers' => ['ip_address' => IpAddressResolver::class, 'user_agent' => UserAgentResolver::class, 'url' => UrlResolver::class],
    'events' => ['created', 'updated'], 'strict' => false, 'exclude' => ['password'], 'empty_values' => false, 'allowed_empty_values' => [],
    'allowed_array_values' => true, 'timestamps' => false, 'threshold' => 0,
    'driver' => 'database', 'drivers' => ['database' => ['table' => 'audits', 'connection' => null]], 'console' => false,
];
