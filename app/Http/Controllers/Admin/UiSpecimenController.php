<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use Illuminate\Contracts\View\View;

/**
 * The admin UI kit's specimen page: every kit part in every state, in the
 * store's admin frame (its props come from the layout's view composer). It
 * reads nothing but the menu and the store's currency, and saves nothing.
 */
class UiSpecimenController extends Controller
{
    public function __invoke(ThemeService $theme): View
    {
        return view('ui.specimen', [
            'currency' => (string) $theme->getDefaultCurrency()?->symbol,
        ]);
    }
}
