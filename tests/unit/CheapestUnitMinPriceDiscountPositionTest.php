<?php

use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitMinPrice\CheapestUnitMinPriceDiscountPosition;
use Lovata\OrdersShopaholic\Classes\PromoMechanism\ItemPriceContainer;
use Lovata\Shopaholic\Classes\Helper\CurrencyHelper;
use Lovata\Toolbox\Classes\Helper\PriceHelper;

beforeEach(function () {
    setPriceHelperDecimals(2);
});

afterEach(function () {
    CurrencyHelper::forgetInstance();
    PriceHelper::forgetInstance();
});

const CHEAPEST_PRODUCT_ID = 648;

function makeCheapestPosition(int $iPositionID, int $iQuantity, float $fPrice = 8.90, int $iOfferID = 0, int $iProductID = CHEAPEST_PRODUCT_ID): object
{
    return (object) [
        'id'            => $iPositionID,
        'quantity'      => $iQuantity,
        'price_value'   => $fPrice,
        'item_id'       => $iOfferID > 0 ? $iOfferID : $iPositionID,
        'property'      => [],
        'currency_code' => 'EUR',
        'offer'         => (object) ['product_id' => $iProductID],
    ];
}

function makeCheapestProcessor(array $arPositionList, ?string $sOrderCurrencyCode = null): object
{
    return new class ($arPositionList, $sOrderCurrencyCode) {
        public function __construct(private array $arPositionList, private ?string $sOrderCurrencyCode)
        {
        }

        public function getPositionList(): array
        {
            return $this->arPositionList;
        }

        public function getOrder()
        {
            if ($this->sOrderCurrencyCode === null) {
                return null;
            }

            return (object) ['currency_code' => $this->sOrderCurrencyCode];
        }

        public function getShippingType()
        {
            return null;
        }

        public function getPaymentMethod()
        {
            return null;
        }
    };
}

function makeCheapestMechanism(int $iGroupSize = 3, int $iUnitsPerGroup = 1, bool $bIsFinal = true, bool $bIncrease = false): CheapestUnitMinPriceDiscountPosition
{
    $arProperty = ['quantity_limit_from' => $iGroupSize, 'quantity_limit' => $iUnitsPerGroup];
    $obMechanism = new CheapestUnitMinPriceDiscountPosition(200, 100, 'percent', $bIsFinal, $arProperty, $bIncrease);
    $obMechanism->setCheckPositionCallback(
        fn ($obPosition) => !empty($obPosition) && $obPosition->offer->product_id === CHEAPEST_PRODUCT_ID
    );

    return $obMechanism;
}

/**
 * Price every line through the mechanism the way the cart and order processors do
 * @return array position ID => [line total, applied flag]
 */
function priceCheapestLines(CheapestUnitMinPriceDiscountPosition $obMechanism, array $arPositionList, ?string $sOrderCurrencyCode = null): array
{
    $obProcessor = makeCheapestProcessor($arPositionList, $sOrderCurrencyCode);
    $arResult = [];
    foreach ($arPositionList as $obPosition) {
        $obPriceContainer = new ItemPriceContainer($obPosition->price_value, $obPosition->price_value, 21, $obPosition->quantity);
        $obPriceContainer = $obMechanism->calculateItemDiscount($obPriceContainer, $obProcessor, $obPosition);
        $arResult[$obPosition->id] = [round($obPriceContainer->price_value, 2), $obMechanism->isApplied()];
    }

    return $arResult;
}

function cheapestLineTotals(CheapestUnitMinPriceDiscountPosition $obMechanism, array $arPositionList, ?string $sOrderCurrencyCode = null): array
{
    return array_map(fn ($arLine) => $arLine[0], priceCheapestLines($obMechanism, $arPositionList, $sOrderCurrencyCode));
}

test('three units of one line bill two at full price and one at a cent', function () {
    $arTotals = cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 3)]);

    expect($arTotals[1])->toBe(17.81);
});

test('two units earn nothing', function () {
    expect(cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 2)])[1])->toBe(17.80);
});

test('three different shades bill the same as three of one shade', function () {
    $arPositionList = [
        makeCheapestPosition(10, 1, 8.90, 6415),
        makeCheapestPosition(20, 1, 8.90, 6416),
        makeCheapestPosition(30, 1, 8.90, 6417),
    ];

    $arTotals = cheapestLineTotals(makeCheapestMechanism(), $arPositionList);

    expect($arTotals)->toBe([10 => 0.01, 20 => 8.90, 30 => 8.90])
        ->and(round(array_sum($arTotals), 2))->toBe(17.81);
});

test('the cheapest unit of every group is the discounted one', function () {
    $arPositionList = [
        makeCheapestPosition(1, 1, 15.00),
        makeCheapestPosition(2, 1, 14.00),
        makeCheapestPosition(3, 1, 13.00),
        makeCheapestPosition(4, 1, 12.00),
        makeCheapestPosition(5, 1, 11.00),
        makeCheapestPosition(6, 1, 10.00),
    ];

    $arTotals = cheapestLineTotals(makeCheapestMechanism(), $arPositionList);

    expect($arTotals)->toBe([1 => 15.00, 2 => 14.00, 3 => 0.01, 4 => 12.00, 5 => 11.00, 6 => 0.01])
        ->and(round(array_sum($arTotals), 2))->toBe(52.02);
});

test('every qualifying line is claimed so final discount is exclusive', function () {
    $arPositionList = [
        makeCheapestPosition(10, 2, 8.90, 6415),
        makeCheapestPosition(20, 2, 8.90, 6416),
        makeCheapestPosition(30, 1, 8.90, 6417),
    ];

    $arLines = priceCheapestLines(makeCheapestMechanism(), $arPositionList);

    expect($arLines[10][1])->toBeTrue()
        ->and($arLines[20][1])->toBeTrue()
        ->and($arLines[30][1])->toBeTrue();
});

test('a non qualifying line is never claimed', function () {
    $arPositionList = [
        makeCheapestPosition(1, 3, 8.90),
        makeCheapestPosition(99, 1, 50.00, 0, 999),
    ];

    $arLines = priceCheapestLines(makeCheapestMechanism(), $arPositionList);

    expect($arLines[1][1])->toBeTrue()
        ->and($arLines[99][1])->toBeFalse()
        ->and($arLines[99][0])->toBe(50.00);
});

test('a cart below the group size claims nothing', function () {
    $arLines = priceCheapestLines(makeCheapestMechanism(), [makeCheapestPosition(1, 2)]);

    expect($arLines[1][1])->toBeFalse();
});

test('a whole number currency order floors at one', function () {
    $arTotals = cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 3, 249.00)], 'NOK');

    expect($arTotals[1])->toBe(499.00);
});

test('a lowercase padded currency code still floors at one', function () {
    $arTotals = cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 3, 249.00)], ' nok ');

    expect($arTotals[1])->toBe(499.00);
});

test('a euro order floors at a cent whatever the display precision', function () {
    setPriceHelperDecimals(0);

    $arTotals = cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 3, 8.90)], 'EUR');

    expect($arTotals[1])->toBe(17.81);
});

test('an order with no currency falls back to a cent floor', function () {
    $obPosition = makeCheapestPosition(1, 3, 8.90);
    $obPosition->currency_code = null;

    expect(cheapestLineTotals(makeCheapestMechanism(), [$obPosition])[1])->toBe(17.81);
});

test('a blank group size makes the mechanism inert instead of throwing', function () {
    $obMechanism = new CheapestUnitMinPriceDiscountPosition(200, 100, 'percent', true, ['quantity_limit' => 1, 'quantity_limit_from' => ''], false);
    $obMechanism->setCheckPositionCallback(fn ($obPosition) => true);

    expect(cheapestLineTotals($obMechanism, [makeCheapestPosition(1, 3)])[1])->toBe(26.70);
});

test('units per group equal to the group size makes the mechanism inert', function () {
    expect(cheapestLineTotals(makeCheapestMechanism(3, 3), [makeCheapestPosition(1, 3)])[1])->toBe(26.70);
});

test('an increase mechanism never applies', function () {
    expect(cheapestLineTotals(makeCheapestMechanism(3, 1, true, true), [makeCheapestPosition(1, 3)])[1])->toBe(26.70);
});

test('a unit already at or below the floor is never raised', function () {
    $arTotals = cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 3, 0.01)]);

    expect($arTotals[1])->toBe(0.03);
});

test('ten units earn three discounted units', function () {
    expect(cheapestLineTotals(makeCheapestMechanism(), [makeCheapestPosition(1, 10)])[1])->toBe(62.33);
});
