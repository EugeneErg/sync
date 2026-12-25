<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

/** Knows the files the clients have brought. How they are brought is not for sync to know. */
interface Files
{
    /**
     * @param string $name made by the client: "file_" and 22 characters
     *
     * @return null|string by what the project knows the file; null when not all of it has come, or it is gone
     */
    public function find(string $account, string $name): ?string;
}
