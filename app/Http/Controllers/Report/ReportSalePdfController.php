<?php

declare(strict_types=1);

namespace App\Http\Controllers\Report;

use App\Http\Controllers\MainController;
use App\Http\Requests\ReportSaleRequest;
use App\Services\PdfRenderService;
use Illuminate\Http\Response;

class ReportSalePdfController extends MainController
{
    public function download(ReportSaleRequest $request, PdfRenderService $pdfRenderService): Response
    {
        $data = $request->reportData();
        $html = view('report.sale_pdf', $data)->render();

        $pdf = $pdfRenderService->render($html);

        $fileName = 'sales_report_'.$data['from']->format('Ymd').'_'.$data['to']->format('Ymd').'.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$fileName.'"');
    }
}
