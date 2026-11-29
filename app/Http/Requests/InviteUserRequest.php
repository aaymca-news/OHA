<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::enum(Role::class)],
            'title' => ['nullable', 'string', 'max:80'],
            'board_movement_id' => ['nullable', 'required_if:role,board,ngs', 'integer', 'exists:movements,id'],
            'confirm_replace' => ['boolean'],
            'chair_mode' => ['nullable', 'in:new,replace'],
            // A National General Secretary's or Board Chairperson's last day of access (optional).
            'access_ends_on' => ['exclude_unless:role,board,ngs', 'nullable', 'date', 'after_or_equal:'.now(config('oha.timezone'))->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['access_ends_on.after_or_equal' => 'Choose today or a later day.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }
}
