<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role, ['admin', 'orang_tua', 'lansia']);
    }

    public function rules(): array
    {
        return [
            'assigned_to' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $actor = $this->user();
                    $assignee = User::find($value);

                    if (! $assignee) {
                        return $fail('Anggota yang dipilih tidak ditemukan.');
                    }

                    if ($assignee->role !== 'remaja') {
                        return $fail('Misi hanya dapat diberikan kepada anggota remaja.');
                    }

                    if (! $assignee->is_active || $assignee->isDeceased()) {
                        return $fail('Anggota yang dipilih tidak aktif.');
                    }

                    /*
                     * Orang tua hanya boleh memberi misi kepada remaja
                     * di keluarganya sendiri. Admin boleh lintas
                     * keluarga; misi akan tercatat di keluarga remaja
                     * tersebut (lihat TaskController::store).
                     */
                    if (
                        ! $actor->isAdmin()
                        && (int) $actor->family_id !== (int) $assignee->family_id
                    ) {
                        return $fail('Misi hanya dapat diberikan kepada remaja di keluarga Anda sendiri.');
                    }
                },
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'reward_amount' => ['required', 'numeric', 'min:1'],
            'due_date' => ['nullable', 'date'],
        ];
    }
}
