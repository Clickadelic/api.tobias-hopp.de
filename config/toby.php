<?php

return [
    'provider' => env('TOBY_AI_PROVIDER'),
    'model' => env('TOBY_AI_MODEL'),
    'openrouter_fallback_enabled' => env('TOBY_OPENROUTER_FALLBACK_ENABLED', false),
    'openrouter_fallback_model' => env('TOBY_OPENROUTER_FALLBACK_MODEL'),
    'profile' => env('TOBY_PROFILE', ''),
    'profile_directory' => base_path('.toby'),
];
