<?php declare(strict_types=1);

/**
 * File path: plugins/logingrupa/extendpromomechanism/classes/promomechanism/cheapestunitminprice/CheapestUnitMinPriceDiscountPosition.php
 */

namespace Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitMinPrice;

use Lovata\OrdersShopaholic\Classes\Item\CartPositionItem;
use Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanism;
use Lovata\OrdersShopaholic\Classes\PromoMechanism\InterfacePromoMechanism;
use Lovata\OrdersShopaholic\Classes\PromoMechanism\ItemPriceContainer;
use Lovata\Shopaholic\Classes\Helper\CurrencyHelper;
use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitAllocator;
use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\PositionPricingTrait;
use Logingrupa\StoreExtender\Classes\Helper\WholeNumberCurrencyConfig;

/**
 * Class CheapestUnitMinPriceDiscountPosition
 * For every full group of "quantity_limit_from" qualifying units, pooled across positions, the cheapest
 * "quantity_limit" of them drop to the smallest price the currency can express.
 * @package Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitMinPrice
 */
class CheapestUnitMinPriceDiscountPosition extends AbstractPromoMechanism implements InterfacePromoMechanism
{
    use PositionPricingTrait;

    const LANG_NAME = 'logingrupa.extendpromomechanism::lang.promo_mechanism_type.cheapest_unit_min_price_discount_position';

    /** @var array|null position ID => discounted unit count, for one processor calculation */
    protected $arDiscountedUnitCountByPositionID;

    /** @var float|null resolved once per calculation; OrderPositionItem::currency_code lazy loads its order */
    protected $fFloorPrice;

    /**
     * Get mechanism type (position|total_position|shipping|total)
     * @return string
     */
    public static function getType(): string
    {
        return self::TYPE_POSITION;
    }

    /**
     * Drop the cheapest units of every full group to the currency floor.
     * Every qualifying line is claimed, including the ones that keep paying, so an exclusive campaign
     * is not undercut by a lower priority mechanism on its own paid units.
     * @param ItemPriceContainer $obPriceContainer
     * @param \Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanismProcessor $obProcessor
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition $obPosition
     * @return ItemPriceContainer
     */
    public function calculateItemDiscount($obPriceContainer, $obProcessor, $obPosition): ItemPriceContainer
    {
        $this->bApplied = false;
        if (!$this->check($obProcessor, $obPosition)) {
            return $obPriceContainer;
        }

        $arCountByPositionID = $this->getDiscountedUnitCountByPositionID($obProcessor);
        if (empty($arCountByPositionID)) {
            return $obPriceContainer;
        }

        $this->bApplied = true;

        $iDiscountedUnitCount = (int) ($arCountByPositionID[(int) $obPosition->id] ?? 0);
        if ($iDiscountedUnitCount < 1) {
            return $obPriceContainer;
        }

        $fFloorPrice = $this->getFloorPrice($obProcessor, $obPosition);
        $arUnitPriceList = $obPriceContainer->getUnitPriceList();
        $iStartIndex = max(0, count($arUnitPriceList) - $iDiscountedUnitCount);

        $bChanged = false;
        for ($iIndex = $iStartIndex; $iIndex < count($arUnitPriceList); $iIndex++) {
            if ($arUnitPriceList[$iIndex] <= $fFloorPrice) {
                continue;
            }

            $arUnitPriceList[$iIndex] = $fFloorPrice;
            $bChanged = true;
        }

        if ($bChanged) {
            $obPriceContainer->addDiscount($arUnitPriceList, $this);
        }

        return $obPriceContainer;
    }

    /**
     * Check discount condition. Invalid configuration makes the mechanism inert instead of throwing,
     * because this runs on every cart read and write.
     * @param \Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanismProcessor $obProcessor
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition|null $obPosition
     * @return bool
     */
    protected function check($obProcessor, $obPosition = null): bool
    {
        if (empty($obPosition) || $this->bIncrease) {
            return false;
        }
        if ((int) $obPosition->quantity < 1) {
            return false;
        }
        if (!parent::check($obProcessor, $obPosition) || !$this->checkPosition($obPosition)) {
            return false;
        }

        return $this->hasValidGroupConfig();
    }

    /**
     * Group size and discounted units must both be set and leave at least one paid unit per group
     * @return bool
     */
    protected function hasValidGroupConfig(): bool
    {
        $iGroupSize = $this->getGroupSize();
        $iUnitsPerGroup = $this->getUnitsPerGroup();

        return $iGroupSize >= 2 && $iUnitsPerGroup >= 1 && $iUnitsPerGroup < $iGroupSize;
    }

    /**
     * Get the discounted unit count of every qualifying position, computed once per calculation
     * @param \Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanismProcessor $obProcessor
     * @return array
     */
    protected function getDiscountedUnitCountByPositionID($obProcessor): array
    {
        if ($this->arDiscountedUnitCountByPositionID !== null) {
            return $this->arDiscountedUnitCountByPositionID;
        }

        $arPositionList = [];
        foreach ($obProcessor->getPositionList() as $obPositionItem) {
            if (!$this->checkPosition($obPositionItem)) {
                continue;
            }

            $arPositionList[] = [
                'id'       => (int) $obPositionItem->id,
                'quantity' => (int) $obPositionItem->quantity,
                'price'    => $this->getUnitBasePrice($obPositionItem),
                'sort'     => $this->getPositionSortKey($obPositionItem),
            ];
        }

        $this->arDiscountedUnitCountByPositionID = CheapestUnitAllocator::instance()->getDiscountedUnitCountByPositionID(
            $arPositionList,
            $this->getGroupSize(),
            $this->getUnitsPerGroup()
        );

        return $this->arDiscountedUnitCountByPositionID;
    }

    /**
     * Identify a line among others sharing its price, using only values copied into the order so the
     * cart and the order pick the same winner.
     *
     * Never read `property` here: on a CartPositionItem it is not a cached attribute, so __get falls
     * through to the price-data accessor, which rebuilds the cart and re-enters this mechanism until
     * memory runs out. item_id and quantity are cached on both sides, and the position ID is the final
     * tie-break, which is enough - once a full group is earned every qualifying line is claimed, so the
     * order total no longer depends on which equal-priced line wins.
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition $obPosition
     * @return string
     */
    protected function getPositionSortKey($obPosition): string
    {
        return sprintf('%020d|%010d', (int) $obPosition->item_id, (int) $obPosition->quantity);
    }

    /**
     * Get the smallest price the position's currency can express.
     * Resolved from persisted data, never from request-scoped display precision, so an order replays the
     * same floor in the backend, the 1C export and a queue job as it charged at checkout.
     * @param \Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanismProcessor $obProcessor
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition $obPosition
     * @return float
     */
    protected function getFloorPrice($obProcessor, $obPosition): float
    {
        if ($this->fFloorPrice !== null) {
            return $this->fFloorPrice;
        }

        $sCurrencyCode = $this->getCurrencyCode($obProcessor, $obPosition);
        if ($sCurrencyCode === null) {
            return $this->fFloorPrice = 0.01;
        }

        $sCurrencyCode = strtoupper(trim($sCurrencyCode));
        if (class_exists(WholeNumberCurrencyConfig::class) && WholeNumberCurrencyConfig::isWholeNumberCurrency($sCurrencyCode)) {
            return $this->fFloorPrice = 1.0;
        }

        return $this->fFloorPrice = 0.01;
    }

    /**
     * @param \Lovata\OrdersShopaholic\Classes\PromoMechanism\AbstractPromoMechanismProcessor $obProcessor
     * @param \Lovata\OrdersShopaholic\Classes\Item\CartPositionItem|\Lovata\OrdersShopaholic\Models\OrderPosition $obPosition
     * @return string|null
     */
    protected function getCurrencyCode($obProcessor, $obPosition): ?string
    {
        if ($obPosition instanceof CartPositionItem) {
            return CurrencyHelper::instance()->getActiveCurrencyCode();
        }

        if (method_exists($obProcessor, 'getOrder')) {
            $obOrder = $obProcessor->getOrder();
            if (!empty($obOrder)) {
                return $obOrder->currency_code;
            }
        }

        return $obPosition->currency_code;
    }

    /**
     * @return int
     */
    protected function getGroupSize(): int
    {
        return (int) $this->getProperty('quantity_limit_from');
    }

    /**
     * @return int
     */
    protected function getUnitsPerGroup(): int
    {
        return (int) $this->getProperty('quantity_limit');
    }
}
