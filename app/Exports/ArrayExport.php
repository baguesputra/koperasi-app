<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

class ArrayExport implements FromArray
{
    public function __construct(private array $array) {}

    public function array(): array
    {
        return array_map(
            static fn ($row) => is_array($row)
                ? array_map([ExcelSanitizer::class, 'sel'], $row)
                : ExcelSanitizer::sel($row),
            $this->array
        );
    }
}
