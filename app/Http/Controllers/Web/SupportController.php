<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function show(Request $request): View
    {
        return view('support', [
            'bookings' => $request->user()?->bookings()->latest()->limit(5)->get() ?? collect(),
        ]);
    }
}
