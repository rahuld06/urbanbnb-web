<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function show(Request $request, Page $page): View
    {
        // Admins can preview an unpublished draft; nobody else sees it.
        abort_unless($page->is_published || $request->user()?->isAdmin(), 404);

        return view('pages.show', ['page' => $page]);
    }
}
