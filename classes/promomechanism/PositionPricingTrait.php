<?php declare(strict_types=1);

/**
 * File path: plugins/logingrupa/extendpromomechanism/classes/promomechanism/PositionPricingTrait.php
 */

namespace Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism;

use Lovata\OrdersShopaholic\Classes\Item\CartPositionItem;

/**
 * Trait PositionPricingTrait
 * @package Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism
 */
trait PositionPricingTrait
{
    /**
     * Get the unit price a position starts from, read the same way the cart and order processors build
     * their price container
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition $obPosition
     * @return float
     */
    protected function getUnitBasePrice($obPosition): float
    {
        if ($obPosition instanceof CartPositionItem) {
            return (float) $obPosition->item->price_value;
        }

        return (float) $obPosition->price_value;
    }
}
