<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Http\Controllers\MainController;
use App\Models\Order;
use App\Services\PdfRenderService;
use Illuminate\Support\Facades\Auth;

class OrderPdfController extends MainController
{
    public function download(int $order_number, PdfRenderService $pdfRenderService)
    {
        $order = Order::where('company_id', Auth::user()->company_id)
            ->where('order_number', $order_number)
            ->firstOrFail();
        $data['order'] = $order;
        $data['showBranch'] = Auth::user()->company->hasSeveralBranches();
        $html = view('order.pdf', $data)->render();

        $pdf = $pdfRenderService->render($html);

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="order_'.$order->order_number.'.pdf"');
    }
}
