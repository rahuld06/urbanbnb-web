<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/** Laravel 11's skeleton ships this class empty; we need $this->authorize(). */
abstract class Controller
{
    use AuthorizesRequests;
}
