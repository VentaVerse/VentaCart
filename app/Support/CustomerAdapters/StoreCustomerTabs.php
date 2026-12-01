<?php

namespace App\Support\CustomerAdapters;

use App\Support\Customers\Contracts\CustomerRecordTabs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/** The store's own tabs on the customer page: Activity, and Store credit while that extension is on. */
class StoreCustomerTabs implements CustomerRecordTabs
{
    public function tabs(Model $customer, bool $mayEdit): array
    {
        $tabs = ['activity' => ['label' => 'Activity', 'view' => 'admin.customers.app.activity']];

        if (Route::has('admin.store-credit.adjust') && View::exists('store-credit::customer-panel')) {
            $tabs['store-credit'] = ['label' => 'Store credit', 'view' => 'store-credit::customer-panel'];
        }

        return $tabs;
    }
}
