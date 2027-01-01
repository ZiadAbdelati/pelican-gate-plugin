<?php

return [
    'domain_suffix' => env('GATESYNC_DOMAIN_SUFFIX', ''),
    'config_path' => env('GATESYNC_CONFIG_PATH', '/data/config.yml'),
    'allowed_egg_tags' => env('GATESYNC_ALLOWED_EGG_TAGS', 'minecraft,gate'),
];
