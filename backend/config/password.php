<?php

return [
    'min_length' => env('PASSWORD_MIN_LENGTH', 8),

    'require_uppercase' => env('PASSWORD_REQUIRE_UPPERCASE', true),

    'require_lowercase' => env('PASSWORD_REQUIRE_LOWERCASE', true),

    'require_numbers' => env('PASSWORD_REQUIRE_NUMBERS', true),

    'require_special_characters' => env('PASSWORD_REQUIRE_SPECIAL_CHARACTERS', true),
];
