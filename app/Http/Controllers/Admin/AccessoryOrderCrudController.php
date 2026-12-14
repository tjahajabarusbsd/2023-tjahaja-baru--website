<?php

namespace App\Http\Controllers\Admin;

use App\Models\AccessoryOrder;

/**
 * Verifikasi pesanan aksesoris dari PWA (status, catatan admin, Point).
 */
class AccessoryOrderCrudController extends StoreOrderCrudController
{
    protected function orderModel(): string
    {
        return AccessoryOrder::class;
    }

    protected function routeSlug(): string
    {
        return 'accessory-order';
    }

    protected function entityLabel(): string
    {
        return 'pesanan aksesoris';
    }

    protected function itemRelation(): string
    {
        return 'accessory';
    }
}
