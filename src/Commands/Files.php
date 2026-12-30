<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Contracts\Files as Brought;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Schema\CommandMethod;

/**
 * The files a command speaks of: finds what the project knows them by behind the names of the client.
 *
 * @internal
 */
final readonly class Files
{
    public function __construct(private ?Brought $brought) {}

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> with the names of the project
     *
     * @throws Failed   when not all of a file is here: the client brings it and sends the command again
     * @throws Rejected
     */
    public function real(CommandMethod $method, array $arguments, string $account): array
    {
        $met = [];

        foreach ($method->files as $file) {
            $given = $arguments[$file->name] ?? null;

            if ($given === null || \is_array($given) !== $file->isList) {
                continue; // whether it may be so is for the hydrator to say
            }

            $real = [];

            foreach ((array) $given as $index => $name) {
                $pointer = "/{$file->name}" . ($file->isList ? "/{$index}" : '');

                if (!\is_string($name) || preg_match('/^file_[\w-]{22}$/D', $name) !== 1 || \in_array($name, $met, true)) {
                    throw new Rejected('invalid_args', "{$pointer}: It must be the name of a file, and each one only once.", [new Violation($pointer, 'file', 'It must be the name of a file, and each one only once.')]);
                }

                $met[] = $name;
                $real[] = $this->brought?->find($account, $name) ?? throw new Failed('file_missing', "The file {$name} is not here: bring it first.");
            }

            $arguments[$file->name] = $file->isList ? $real : $real[0] ?? null;
        }

        return $arguments;
    }
}
