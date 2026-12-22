<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use RuntimeException;

/** The user may not read this at all. */
final class Denied extends RuntimeException {}
