<?php

return [
    'stateful' => [],
    'guard' => [], // hanya bearer token, tanpa sesi/cookie
    'expiration' => null, // masa berlaku diatur per token lewat expires_at
    'token_prefix' => '',
];
