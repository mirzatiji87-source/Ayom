<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TopUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isOrangTua();
    }

    public function rules(): array
    {
        return [
            // Rupiah utuh: nominal desimal akan terpotong saat
            // dikirim ke Midtrans sebagai gross_amount integer.
            'amount' => ['required', 'integer', 'min:1000'],
        ];
    }
}