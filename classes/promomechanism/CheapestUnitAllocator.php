<?php declare(strict_types=1);

/**
 * File path: plugins/logingrupa/extendpromomechanism/classes/promomechanism/CheapestUnitAllocator.php
 */

namespace Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism;

use InvalidArgumentException;
use October\Rain\Support\Traits\Singleton;

/**
 * Class CheapestUnitAllocator
 * @package Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism
 */
class CheapestUnitAllocator
{
    use Singleton;

    /**
     * Count how many units of each position fall to the floor price.
     *
     * Units pool across every qualifying position. Full groups form from the highest base price down,
     * so with group size 3 the prices 15,14,13,12,11,10 group as 15/14/13 then 12/11/10 and the cheapest
     * unit of each group (13 and 10) is discounted. Units outside the last full group never are.
     *
     * Grouping decides how many units are discounted AT EACH PRICE; which line carries them is then a
     * separate, ascending-identity decision, so lines sharing a price always resolve the same way in the
     * cart and in the order.
     *
     * Each position entry is ['id' => int, 'quantity' => int, 'price' => float, 'sort' => string],
     * where 'sort' canonically identifies the line among others sharing its price.
     *
     * @param array $arPositionList
     * @param int   $iGroupSize     units in one group
     * @param int   $iUnitsPerGroup cheapest units discounted per full group
     * @return array position ID => discounted unit count, positions with none omitted
     */
    public function getDiscountedUnitCountByPositionID(array $arPositionList, int $iGroupSize, int $iUnitsPerGroup): array
    {
        if ($iGroupSize < 2) {
            throw new InvalidArgumentException("Group size must be at least 2, got: {$iGroupSize}");
        }
        if ($iUnitsPerGroup < 1 || $iUnitsPerGroup >= $iGroupSize) {
            throw new InvalidArgumentException("Units per group must be between 1 and ".($iGroupSize - 1).", got: {$iUnitsPerGroup}");
        }

        $arPositionList = $this->getSortedPositionList($arPositionList);
        $arDiscountedCountByPrice = $this->getDiscountedCountByPrice($arPositionList, $iGroupSize, $iUnitsPerGroup);

        return $this->assignByPrice($arPositionList, $arDiscountedCountByPrice);
    }

    /**
     * Drop empty lines and order by descending price, then ascending identity
     * @param array $arPositionList
     * @return array
     */
    protected function getSortedPositionList(array $arPositionList): array
    {
        $arResult = [];
        foreach ($arPositionList as $arPosition) {
            $iQuantity = (int) ($arPosition['quantity'] ?? 0);
            if ($iQuantity < 1) {
                continue;
            }

            $arResult[] = [
                'id'       => (int) $arPosition['id'],
                'quantity' => $iQuantity,
                'price'    => (float) ($arPosition['price'] ?? 0),
                'sort'     => (string) ($arPosition['sort'] ?? ''),
            ];
        }

        usort($arResult, function ($arPrev, $arNext) {
            return [$arNext['price'], $arPrev['sort'], $arPrev['id']]
                <=> [$arPrev['price'], $arNext['sort'], $arNext['id']];
        });

        return $arResult;
    }

    /**
     * Walk the pooled units most expensive first and count the discounted slots at each price
     * @param array $arPositionList sorted
     * @param int   $iGroupSize
     * @param int   $iUnitsPerGroup
     * @return array price as string key => discounted unit count
     */
    protected function getDiscountedCountByPrice(array $arPositionList, int $iGroupSize, int $iUnitsPerGroup): array
    {
        $arUnitPriceList = [];
        foreach ($arPositionList as $arPosition) {
            $arUnitPriceList = array_merge($arUnitPriceList, array_fill(0, $arPosition['quantity'], $arPosition['price']));
        }

        $arResult = [];
        $iFullGroupCount = intdiv(count($arUnitPriceList), $iGroupSize);
        for ($iGroupIndex = 0; $iGroupIndex < $iFullGroupCount; $iGroupIndex++) {
            $iGroupEndIndex = ($iGroupIndex + 1) * $iGroupSize;
            for ($iOffset = 1; $iOffset <= $iUnitsPerGroup; $iOffset++) {
                $sPriceKey = $this->getPriceKey($arUnitPriceList[$iGroupEndIndex - $iOffset]);
                $arResult[$sPriceKey] = ($arResult[$sPriceKey] ?? 0) + 1;
            }
        }

        return $arResult;
    }

    /**
     * Hand each price's discounted units to the lines carrying that price, ascending identity first
     * @param array $arPositionList sorted
     * @param array $arDiscountedCountByPrice
     * @return array
     */
    protected function assignByPrice(array $arPositionList, array $arDiscountedCountByPrice): array
    {
        $arResult = [];
        foreach ($arPositionList as $arPosition) {
            $sPriceKey = $this->getPriceKey($arPosition['price']);
            $iRemaining = $arDiscountedCountByPrice[$sPriceKey] ?? 0;
            if ($iRemaining < 1) {
                continue;
            }

            $iTaken = min($iRemaining, $arPosition['quantity']);
            $arResult[$arPosition['id']] = $iTaken;
            $arDiscountedCountByPrice[$sPriceKey] = $iRemaining - $iTaken;
        }

        return $arResult;
    }

    /**
     * Key a price by its minor units so float comparison never decides an allocation
     * @param float $fPrice
     * @return string
     */
    protected function getPriceKey(float $fPrice): string
    {
        return number_format($fPrice, 4, '.', '');
    }
}
