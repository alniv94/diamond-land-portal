<?php

return ['default' => 'local', 'disks' => ['local' => ['driver' => 'local', 'root' => env('OWNER_PORTAL_SHARED_STORAGE_ROOT', storage_path('app/private')), 'throw' => true]]];
