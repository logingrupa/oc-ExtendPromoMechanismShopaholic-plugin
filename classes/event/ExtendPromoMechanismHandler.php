<?php declare(strict_types=1);

/**
 * File path: plugins/logingrupa/extendpromomechanism/classes/event/ExtendPromoMechanismHandler.php
 */

namespace Logingrupa\ExtendPromoMechanism\Classes\Event;

use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\BundlePrice\BundlePriceDiscountPosition;
use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitMinPrice\CheapestUnitMinPriceDiscountPosition;
use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\SpecificPriceByQuantity\SpecificPriceByQuantityDiscountPosition;
use Lovata\OrdersShopaholic\Classes\PromoMechanism\PromoMechanismStore;

/**
 * Class ExtendPromoMechanismHandler
 * @package Logingrupa\ExtendPromoMechanism\Classes\Event
 */
class ExtendPromoMechanismHandler
{
    /**
     * Subscribe to events
     * @param mixed $obEvent
     * @return void
     */
    public function subscribe($obEvent): void
    {
        $obEvent->listen(PromoMechanismStore::EVENT_ADD_PROMO_MECHANISM_CLASS, function () {
            return [
                SpecificPriceByQuantityDiscountPosition::class,
                BundlePriceDiscountPosition::class,
                CheapestUnitMinPriceDiscountPosition::class,
            ];
        });
    }
}