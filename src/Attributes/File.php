<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;
use EugeneErg\Sync\Contracts\Files;

/**
 * The argument of a command is a file: a string, or an array of them. The front gives the name it has made for the file, and
 * the handler gets what {@see Files} knows it by. The command waits until the file has come.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class File {}
