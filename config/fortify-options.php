<?php

return [
    'two-factor-authentication' => [
        'confirm' => true,
        'confirmPassword' => true,
        'secret-length' => 32, // Fortify counts Base32 characters, each encoding five bits.
    ],
];
