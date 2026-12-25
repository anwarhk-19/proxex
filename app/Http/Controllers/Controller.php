<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** The signed-in person's own shop. Nobody can name another one in a request. */
    protected function shop(Request $request): Shop
    {
        return $this->user($request)->shop ?? abort(404);
    }
}
