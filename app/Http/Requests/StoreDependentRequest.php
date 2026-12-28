<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDependentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->canCreateDependents();
    }

    public function rules(): array
    {
        /*
         * Request ini dipakai untuk membuat akun anggota (store)
         * dan mengubah data anggota (update). Saat update, yang
         * diubah hanya nama/email/telepon/tanggal lahir, jadi
         * password, role, dan family_id tidak boleh diwajibkan,
         * dan email unik harus mengabaikan email anggota itu
         * sendiri agar edit tanpa mengganti email tidak gagal.
         */
        $member = $this->route('user');

        if ($member instanceof User) {
            return [
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($member->id),
                ],
                'phone' => ['nullable', 'string', 'max:20'],
                'date_of_birth' => ['nullable', 'date'],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['orang_tua', 'lansia', 'remaja'])],
            'phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date'],
            // hanya admin yang boleh (dan wajib) memilih family_id manual
            'family_id' => [
                Rule::requiredIf(fn () => $this->user()->isAdmin()),
                'nullable',
                'exists:families,id',
            ],
            'daily_limit' => ['nullable', 'numeric', 'min:0'],
            'monthly_limit' => ['nullable', 'numeric', 'min:0'],
            'approval_threshold' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
