<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class SupplierInvoiceUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->can('create transaction') ?? false;
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'mimes:pdf,xml,jpg,jpeg,png', 'max:10240'],
        ];
    }
}
