<?php

/*
 * Alamat service untuk gateway PHP. Untuk mode multi-laptop, ganti 127.0.0.1 dengan IP laptop
 * tempat service itu berjalan. Bila memakai Nginx, ubah juga gateway/nginx.conf.
 */
return [
    'auth' => ['http://127.0.0.1:8000'],
    'transaction' => ['http://127.0.0.1:8001', 'http://127.0.0.1:8002', 'http://127.0.0.1:8003'],
    'worker' => ['http://127.0.0.1:8004'],
];
