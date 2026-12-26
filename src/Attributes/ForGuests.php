<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/**
 * Those who have not signed in may read by the method too. Without it a guest gets nothing: neither by a #[Read], nor by a
 * #[Lookup], nor by a #[ListOf].
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class ForGuests {}
