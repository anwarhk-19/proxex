<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used by the shop's owner on the shop's own route, and by the Master Admin on the admin route. */
class SaveShopProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        /** @var Shop $shop */
        $shop = $this->route('shop');

        return ($this->routeIs('admin.*') && $user->role === UserRole::MasterAdmin)
            || $user->can('updateProfile', $shop);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return self::profileRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return self::profileMessages();
    }

    /** @return array<string, list<mixed>> */
    public static function profileRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'tax_number' => ['nullable', 'string', 'max:32'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /** @return array<string, string> */
    public static function profileMessages(): array
    {
        return [
            'phone.regex' => 'Use only digits, spaces and + ( ) - . in the phone number.',
            'brand_color.regex' => 'Use a colour like #1d5fe0.',
        ];
    }
}
