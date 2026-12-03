<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'token_name' => ['required', 'string', 'max:100'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', 'distinct'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pemilik token wajib dipilih.',
            'user_id.exists' => 'Pengguna pemilik token tidak ditemukan.',
            'token_name.required' => 'Nama token / perangkat wajib diisi.',
            'abilities.required' => 'Pilih minimal satu hak akses (ability) untuk token.',
            'abilities.min' => 'Pilih minimal satu hak akses (ability) untuk token.',
            'expires_in_days.min' => 'Masa berlaku minimal 1 hari.',
            'expires_in_days.max' => 'Masa berlaku maksimal 365 hari.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $targetUser = User::find($this->integer('user_id'));
                if ($targetUser === null) {
                    return;
                }

                $requested = array_values(array_unique(array_map('strval', (array) $this->input('abilities', []))));
                $disallowed = array_values(array_diff($requested, $targetUser->defaultApiAbilities()));

                if ($disallowed !== []) {
                    $validator->errors()->add(
                        'abilities',
                        'Role '.$targetUser->role.' tidak diizinkan memiliki ability: '.implode(', ', $disallowed).'.',
                    );
                }
            },
        ];
    }
}
