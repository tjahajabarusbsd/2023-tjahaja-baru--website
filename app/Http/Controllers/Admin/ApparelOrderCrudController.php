<?php

namespace App\Http\Controllers\Admin;

use App\Models\ApparelOrder;

/**
 * Verifikasi pesanan apparel dari PWA (status, catatan admin, Point).
 */
class ApparelOrderCrudController extends StoreOrderCrudController
{
    protected function orderModel(): string
    {
        return ApparelOrder::class;
    }

    protected function routeSlug(): string
    {
        return 'apparel-order';
    }

    protected function entityLabel(): string
    {
        return 'pesanan apparel';
    }

    protected function itemRelation(): string
    {
        return 'apparel';
    }
}
