<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CreateShopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::MasterAdmin;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...SaveShopProfileRequest::profileRules(),
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'string', 'lowercase', 'email', 'max:255', $this->canOwnShops(...)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return SaveShopProfileRequest::profileMessages();
    }

    /** One person may own several shops, but an employee or admin account cannot own any. */
    private function canOwnShops(string $attribute, mixed $value, Closure $fail): void
    {
        $user = User::withTrashed()->where('email', $value)->first();

        if ($user !== null && ($user->trashed() || $user->role !== UserRole::ShopOwner || $user->status !== UserStatus::Active)) {
            $fail('This email address belongs to an account that cannot own a shop.');
        }
    }
}
