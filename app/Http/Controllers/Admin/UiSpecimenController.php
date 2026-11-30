<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use App\Support\AdminShell;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The admin UI kit's specimen page: every kit part in every state, in the
 * store's admin frame. It reads nothing but the menu and the store's
 * currency, and saves nothing.
 */
class UiSpecimenController extends Controller
{
    public function __invoke(Request $request, ThemeService $theme): View
    {
        return view('ui.specimen', [
            'shell' => AdminShell::props($request->user()),
            'currency' => (string) $theme->getDefaultCurrency()?->symbol,
        ]);
    }
}
