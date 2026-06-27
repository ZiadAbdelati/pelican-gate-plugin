<?php

return [
    'subdomain' => 'Gate Subdomain',
    'subdomain_help' => 'Lowercase letters and numbers only. The full address is this plus the domain suffix.',
    'nav_label' => 'Gate Subdomain',
    'connect_address' => 'Connect address',
    'copied' => 'Connect address copied to clipboard',
    'copy_tooltip' => 'Click to copy',
    'domain_suffix' => 'Domain suffix',
    'domain_suffix_help' => 'Appended to each subdomain, e.g. ".mc.example.com" (survival -> survival.mc.example.com).',
    'config_path' => 'Gate config path',
    'config_path_help' => 'Absolute path to Gate\'s config.yml as seen by the panel container, e.g. /var/lib/gate/config.yml.',
    'notifications' => [
        'settings_saved' => 'Settings saved and Gate config synced',
        'synced_body' => 'Wrote :routes route(s) to :path',
        'write_failed' => 'Failed to write Gate config',
    ],
];
