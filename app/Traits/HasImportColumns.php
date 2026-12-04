<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

trait HasImportColumns
{
    private const array SKIP_COLUMNS = [
        'id', 'company_id', 'seller_id', 'source_id',
        'created_at', 'updated_at',
        'created_by', 'updated_by', 'deleted_by', 'deleted_at',
        'latitude', 'longitude', 'opt_in',
        'phone_verified', 'phone2_verified', 'mobile_verified', 'email_verified', 'website_verified',
    ];

    /**
     * Column named by a database error such as "Data too long for column 'vat'".
     */
    private const string ERROR_COLUMN_PATTERN = "/\\bcolumn '([^']+)'/i";

    /**
     * Column name of each position of the header, without surrounding spaces.
     *
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function buildColumnMap(array $header): array
    {
        $map = [];

        foreach ($header as $index => $column) {
            $map[trim((string) $column)] = $index;
        }

        return $map;
    }

    /**
     * Copies the row values to the model. A value its setter rejects, such as a text that is not a date,
     * is discarded so the rest of the row can still be imported, and its column is returned to report it.
     *
     * @param  list<string|null>  $data
     * @param  array<string, int>  $columnMap
     * @return list<string>
     */
    private function fillFromRow(Model $model, array $data, array $columnMap): array
    {
        $invalidColumns = [];

        foreach ($columnMap as $column => $index) {
            if (in_array($column, self::SKIP_COLUMNS, true) || ! isset($data[$index])) {
                continue;
            }

            try {
                $model->$column = $data[$index];
            } catch (\Throwable) {
                $invalidColumns[] = $column;
            }
        }

        return $invalidColumns;
    }

    /**
     * Problem of a row for the summary shown after the import. Rows are numbered as in a spreadsheet,
     * so the header is row 1. The error itself stays in the log: at most the column it names is shown.
     */
    private function rowIssue(int $row, ?string $column = null, ?\Throwable $error = null): string
    {
        if ($error === null) {
            return __('Row :row: the value of the :column column is not valid and was discarded.', ['row' => $row, 'column' => $column]);
        }

        if ($error instanceof QueryException && preg_match(self::ERROR_COLUMN_PATTERN, $error->getMessage(), $match) === 1) {
            return __('Row :row was not imported: the value of the :column column is not valid.', ['row' => $row, 'column' => $match[1]]);
        }

        return __('Row :row was not imported. Check its values.', ['row' => $row]);
    }
}
