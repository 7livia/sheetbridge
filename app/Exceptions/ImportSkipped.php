<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a mapping is deliberately not imported to protect existing data
 * (empty tab, no matching headers). Logged as "Skipped", not as an error.
 */
class ImportSkipped extends RuntimeException
{
}