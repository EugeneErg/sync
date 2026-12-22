<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use RuntimeException;

/** The request does not follow the protocol. */
final class Malformed extends RuntimeException {}
