<?php

namespace App\Users;

final class StudentImportReport
{
    /**
     * @param  list<StudentImportRow>  $rows
     */
    public function __construct(public array $rows) {}

    public function createdCount(): int
    {
        return count(array_filter($this->rows, fn (StudentImportRow $row): bool => $row->created));
    }

    public function failedCount(): int
    {
        return count($this->rows) - $this->createdCount();
    }
}
