<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\MainController;
use App\Http\Requests\ImportRequest;
use App\Models\Customer;
use App\Traits\HasImportColumns;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CustomerImportSaveController extends MainController
{
    use HasImportColumns;

    private const string CUSTOMER_REDIRECT_URL = '/customer';

    /**
     * @return Application|RedirectResponse|Redirector
     */
    public function save(ImportRequest $request)
    {
        $issues = [];
        $file = $request->file('upload');

        $filePath = $file->path();

        try {
            $handle = fopen($filePath, 'r');
        } catch (\Throwable $t) {
            return redirect(self::CUSTOMER_REDIRECT_URL)->withErrors(__("Can't read uploaded file"));
        }

        $row = 1;
        $successfulImports = 0;
        $separator = $request->input('separator') ?: ';';

        $header = fgetcsv($handle, 0, $separator);

        if ($header === false) {
            fclose($handle);

            return redirect(self::CUSTOMER_REDIRECT_URL)->withErrors(__('Empty file'));
        }

        $columnMap = $this->buildColumnMap($header);

        while (($data = fgetcsv($handle, 0, $separator)) !== false) {
            $row++;

            if (empty($data[0])) {
                continue;
            }

            try {
                $customer = $this->newCustomer();
                $invalidColumns = $this->fillFromRow($customer, $data, $columnMap);
                $customer->save();
                $successfulImports++;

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
            $successfulImports === 0 => 'error',
            $issues !== [] => 'warning',
            default => 'success',
        };
        $message = $successfulImports > 0 ? __('Customers imported successfully, with :count errors.', ['count' => count($issues)]) : __('An error occurred while importing customers.');

        $response = [
            'status' => $status,
            'message' => $message,
            'count' => $successfulImports,
            'import_issues' => $issues,
        ];

        return redirect(self::CUSTOMER_REDIRECT_URL)->with($response);
    }

    private function newCustomer(): Customer
    {
        $customer = new Customer;
        $customer->company_id = Auth::user()->company_id;
        $customer->seller_id = Auth::user()->id;

        return $customer;
    }
}
