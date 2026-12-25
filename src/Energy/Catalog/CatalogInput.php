<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use DateTimeImmutable;
use DomainException;

final readonly class CatalogInput
{
    private function __construct(
        public string $fileName,
        public string $editionDate,
        public ?string $localPath,
    ) {}

    public static function fromFile(string $fileName, ?string $localPath = null): self
    {
        if (!preg_match('/^PO_Offerte_E_MLIBERO_(\d{8})\.xml$/D', $fileName, $matches)) {
            throw new DomainException('Nome file atteso PO_Offerte_E_MLIBERO_AAAAMMGG.xml.');
        }

        $date = DateTimeImmutable::createFromFormat('!Ymd', $matches[1]);
        if ($date === false || $date->format('Ymd') !== $matches[1]) {
            throw new DomainException('Data del catalogo non valida.');
        }

        return new self($fileName, $date->format('Y-m-d'), $localPath);
    }

    /**
     * @param list<string> $paths
     * @return list<self>
     */
    public static function localFiles(array $paths): array
    {
        $inputs = [];
        foreach ($paths as $path) {
            $inputs[] = self::fromFile(basename($path), $path);
        }
        usort($inputs, static fn(self $a, self $b): int => $a->editionDate <=> $b->editionDate);

        return $inputs;
    }
}
