<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class UserController
{
    /**
     * @return array<string, int|string>
     */
    public function show(Request $request): array
    {
        $user = ['id' => 1, 'name' => 'Ada'];
        if ($request->query('fields') === 'nickname') {
            $user['nickname'] = 'A';
        }

        return $user;
    }
}
