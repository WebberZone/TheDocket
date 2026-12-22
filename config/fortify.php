<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'username' => 'email',
    'email' => 'email',
    'home' => '/unread',
    'views' => false,
    'features' => [
        Features::passkeys(['confirmPassword' => true]),
        Features::twoFactorAuthentication(),
    ],
];
