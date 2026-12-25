<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Shop;
use App\Models\ShopBranch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::MasterAdmin;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var Shop $shop */
        $shop = $this->route('shop');
        $branch = $this->route('branch');

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required', 'string', 'max:20', 'uppercase', 'alpha_dash:ascii',
                Rule::unique('shop_branches', 'code')->where('shop_id', $shop->id)
                    ->ignore($branch instanceof ShopBranch ? $branch->id : null),
            ],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }
}
