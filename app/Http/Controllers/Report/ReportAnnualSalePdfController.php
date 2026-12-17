<?php

declare(strict_types=1);

namespace App\Http\Controllers\Report;

use App\Http\Controllers\MainController;
use App\Http\Requests\ReportAnnualSaleRequest;
use App\Services\PdfRenderService;
use Illuminate\Http\Response;

class ReportAnnualSalePdfController extends MainController
{
    public function download(ReportAnnualSaleRequest $request, PdfRenderService $pdfRenderService): Response
    {
        $data = $request->annualReportData();

        $pdf = $pdfRenderService->render(view('report.annual_sale_pdf', $data)->render());

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="annual_sales_report_'.$data['year'].'.pdf"');
    }
}
