<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class GreetingController
{
    /**
     * @return array{message: string}
     */
    public function __invoke(Request $request): array
    {
        $name = $request->query('name');
        abort_unless(is_string($name) && $name !== '', 400);

        return ['message' => "Hello, $name!"];
    }
}
