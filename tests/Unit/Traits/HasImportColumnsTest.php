<?php

declare(strict_types=1);

namespace Tests\Unit\Traits;

use App\Traits\HasImportColumns;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class HasImportColumnsTest extends TestCase
{
    #[Test]
    public function a_database_error_shows_only_the_column_it_names(): void
    {
        $error = new QueryException('mysql', 'insert into `lead` (`vat`) values (?)', ['secret-value'], new PDOException("SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'vat' at row 1"));

        $issue = $this->importer()->issue(3, error: $error);

        $this->assertSame(__('Row :row was not imported: the value of the :column column is not valid.', ['row' => 3, 'column' => 'vat']), $issue);
    }

    #[Test]
    public function any_other_error_shows_a_generic_message_without_its_details(): void
    {
        $issue = $this->importer()->issue(7, error: new RuntimeException('SQLSTATE[HY000] [2002] Connection refused to db.internal'));

        $this->assertSame(__('Row :row was not imported. Check its values.', ['row' => 7]), $issue);
        $this->assertStringNotContainsString('db.internal', $issue);
    }

    #[Test]
    public function a_discarded_value_names_its_row_and_column(): void
    {
        $this->assertSame(
            __('Row :row: the value of the :column column is not valid and was discarded.', ['row' => 2, 'column' => 'dob']),
            $this->importer()->issue(2, 'dob'),
        );
    }

    private function importer(): object
    {
        return new class
        {
            use HasImportColumns;

            public function issue(int $row, ?string $column = null, ?\Throwable $error = null): string
            {
                return $this->rowIssue($row, $column, $error);
            }
        };
    }
}
