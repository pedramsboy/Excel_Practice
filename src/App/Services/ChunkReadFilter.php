<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class ChunkReadFilter implements IReadFilter
{
    private int $startRow = 0;
    private int $endRow = 0;
    private array $columns = [];

    public function __construct(int $startRow, int $endRow, array $columns = [])
    {
        $this->startRow = $startRow;
        $this->endRow = $endRow;
        $this->columns = $columns;
    }

    public function readCell(string $column, int $row, string $worksheetName = ''): bool
    {
        // Only read the rows and columns specified
        if ($row >= $this->startRow && $row <= $this->endRow) {
            if (empty($this->columns) || in_array($column, $this->columns)) {
                return true;
            }
        }
        return false;
    }
}