<?php

declare(strict_types=1);

namespace App\Http\Controllers\Lead;

use App\Http\Controllers\MainController;
use App\Http\Requests\ImportRequest;
use App\Models\Lead;
use App\Traits\HasImportColumns;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class LeadImportSaveController extends MainController
{
    use HasImportColumns;

    private const string LEAD_REDIRECT_URL = '/lead';

    /**
     * @return Application|RedirectResponse|Redirector
     */
    public function save(ImportRequest $request)
    {
        $file = $request->file('upload');

        $allowedExtensions = ['csv'];
        if (! in_array($file->getClientOriginalExtension(), $allowedExtensions)) {
            return redirect(self::LEAD_REDIRECT_URL)->withErrors(__('Invalid file type. Only CSV files allowed.'));
        }

        $filePath = $file->path();

        try {
            $handle = fopen($filePath, 'r');
        } catch (\Throwable $t) {
            return redirect(self::LEAD_REDIRECT_URL)->withErrors(__("Can't read uploaded file"));
        }

        $row = 1;
        $rowCount = 0;
        $issues = [];
        $separator = (! empty($request->separator)) ? $request->separator : ';';

        $header = fgetcsv($handle, 0, $separator);

        if ($header === false) {
            fclose($handle);

            return redirect(self::LEAD_REDIRECT_URL)->withErrors(__('Empty file'));
        }

        $columnMap = $this->buildColumnMap($header);

        while (($data = fgetcsv($handle, 0, $separator)) !== false) {
            $row++;

            if (empty($data[0])) {
                continue;
            }

            try {
                $lead = $this->newLead();
                $invalidColumns = $this->fillFromRow($lead, $data, $columnMap);
                $lead->save();
                $rowCount++;

                foreach ($invalidColumns as $column) {
                    $issues[] = $this->rowIssue($row, $column);
                }
            } catch (\Throwable $t) {
                Log::error($t->getMessage().' | row number:'.$row);
                $issues[] = $this->rowIssue($row, error: $t);
            }
        }
        fclose($handle);

        $status = match (true) {
            $rowCount === 0 => 'error',
            $issues !== [] => 'warning',
            default => 'success',
        };

        return redirect(self::LEAD_REDIRECT_URL)->with([
            'status' => $status,
            'message' => ($rowCount > 0) ? 'Leads imported :count successfully' : 'An error occurred while importing leads',
            'count' => $rowCount,
            'import_issues' => $issues,
        ]);
    }

    private function newLead(): Lead
    {
        $lead = new Lead;
        $lead->company_id = Auth::user()->company_id;
        $lead->seller_id = Auth::user()->id;

        return $lead;
    }
}
