<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\UserRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use UserRules;

    protected function prepareForValidation(): void
    {
        $this->normaliseUsername();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => $this->usernameRules(),
            // Required here (unlike admin-created users) so password reset by email works.
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ];
    }
}
