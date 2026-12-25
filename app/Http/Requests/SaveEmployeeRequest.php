<?php

namespace App\Http\Requests;

use App\Access\ShopMembership;
use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Policies\ShopEmployeePolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used to invite an employee and to edit one. An existing employee's email cannot change. */
class SaveEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->employee();

        return $employee === null
            ? $this->actor()->can('create', [ShopEmployee::class, $this->shop()])
            : $this->actor()->can('update', $employee);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'string', Rule::exists('shop_branches', 'public_id')
                ->where('shop_id', $this->shop()->id)->whereNull('deleted_at')],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['distinct', Rule::enum(EmployeePermission::class), $this->withinOwnAuthority(...)],
        ];

        if ($this->employee() === null) {
            $rules['email'] = ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.unique' => 'This email address already has an account. Use a different one.'];
    }

    public function branchId(): ?int
    {
        $branch = $this->validated('branch');

        return $branch === null ? null : ShopBranch::query()->where('public_id', $branch)->firstOrFail()->id;
    }

    public function shop(): Shop
    {
        /** @var Shop */
        return $this->route('shop');
    }

    private function employee(): ?ShopEmployee
    {
        $employee = $this->route('employee');

        return $employee instanceof ShopEmployee ? $employee : null;
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    private function withinOwnAuthority(string $attribute, mixed $value, Closure $fail): void
    {
        $permission = is_string($value) ? EmployeePermission::tryFrom($value) : null;
        $manager = ShopMembership::active($this->actor(), $this->shop());

        if ($permission !== null && ($manager === null || ! ShopEmployeePolicy::mayGrant($manager, $permission))) {
            $fail('You cannot grant a permission you do not have.');
        }
    }
}
