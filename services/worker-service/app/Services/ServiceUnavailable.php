<?php

namespace App\Services;

use RuntimeException;

/** Service tujuan mati, terlalu lambat, atau circuit breaker-nya sedang terbuka. */
class ServiceUnavailable extends RuntimeException {}
