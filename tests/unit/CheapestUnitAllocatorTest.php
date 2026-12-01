<?php

use Logingrupa\ExtendPromoMechanism\Classes\PromoMechanism\CheapestUnitAllocator;

function allocateCheapestUnits(array $arPositionList, int $iGroupSize = 3, int $iUnitsPerGroup = 1): array
{
    return CheapestUnitAllocator::instance()->getDiscountedUnitCountByPositionID($arPositionList, $iGroupSize, $iUnitsPerGroup);
}

function cheapestUnitPosition(int $iId, int $iQuantity, float $fPrice, string $sSort = ''): array
{
    return ['id' => $iId, 'quantity' => $iQuantity, 'price' => $fPrice, 'sort' => $sSort !== '' ? $sSort : (string) $iId];
}

test('two units do not earn a group', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 2, 8.90)]))->toBe([]);
});

test('three units of one line earn one discounted unit', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 3, 8.90)]))->toBe([1 => 1]);
});

test('five units still earn only one discounted unit', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 5, 8.90)]))->toBe([1 => 1]);
});

test('six units earn two discounted units', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 6, 8.90)]))->toBe([1 => 2]);
});

test('ten units earn three discounted units', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 10, 8.90)]))->toBe([1 => 3]);
});

test('three different shades of one product pool into one group', function () {
    $arPositionList = [
        cheapestUnitPosition(1, 1, 8.90),
        cheapestUnitPosition(2, 1, 8.90),
        cheapestUnitPosition(3, 1, 8.90),
    ];

    expect(allocateCheapestUnits($arPositionList))->toBe([1 => 1]);
});

test('units split two plus two plus one pool into one group', function () {
    $arPositionList = [
        cheapestUnitPosition(1, 2, 8.90),
        cheapestUnitPosition(2, 2, 8.90),
        cheapestUnitPosition(3, 1, 8.90),
    ];

    expect(array_sum(allocateCheapestUnits($arPositionList)))->toBe(1);
});

test('the cheapest unit of every group is the discounted one', function () {
    $arPositionList = [
        cheapestUnitPosition(1, 1, 15.00),
        cheapestUnitPosition(2, 1, 14.00),
        cheapestUnitPosition(3, 1, 13.00),
        cheapestUnitPosition(4, 1, 12.00),
        cheapestUnitPosition(5, 1, 11.00),
        cheapestUnitPosition(6, 1, 10.00),
    ];

    expect(allocateCheapestUnits($arPositionList))->toBe([3 => 1, 6 => 1]);
});

test('grouping runs from the dearest unit down regardless of input order', function () {
    $arPositionList = [
        cheapestUnitPosition(6, 1, 10.00),
        cheapestUnitPosition(3, 1, 13.00),
        cheapestUnitPosition(1, 1, 15.00),
        cheapestUnitPosition(5, 1, 11.00),
        cheapestUnitPosition(4, 1, 12.00),
        cheapestUnitPosition(2, 1, 14.00),
    ];

    expect(allocateCheapestUnits($arPositionList))->toBe([3 => 1, 6 => 1]);
});

test('lines sharing a price are ordered by identity so the same line always wins', function () {
    $arForward = [
        cheapestUnitPosition(10, 1, 8.90, '6415'),
        cheapestUnitPosition(20, 1, 8.90, '6416'),
        cheapestUnitPosition(30, 1, 8.90, '6417'),
    ];
    $arReversed = [
        cheapestUnitPosition(30, 1, 8.90, '6417'),
        cheapestUnitPosition(20, 1, 8.90, '6416'),
        cheapestUnitPosition(10, 1, 8.90, '6415'),
    ];

    expect(allocateCheapestUnits($arForward))->toBe([10 => 1])
        ->and(allocateCheapestUnits($arReversed))->toBe([10 => 1]);
});

test('reversed row ids do not change which line wins when identity is equal', function () {
    $arLowIdFirst = [
        cheapestUnitPosition(1, 1, 8.90, '6415'),
        cheapestUnitPosition(2, 1, 8.90, '6415'),
        cheapestUnitPosition(3, 1, 8.90, '6415'),
    ];
    $arHighIdFirst = [
        cheapestUnitPosition(3, 1, 8.90, '6415'),
        cheapestUnitPosition(2, 1, 8.90, '6415'),
        cheapestUnitPosition(1, 1, 8.90, '6415'),
    ];

    expect(allocateCheapestUnits($arLowIdFirst))->toBe(allocateCheapestUnits($arHighIdFirst));
});

test('two cheapest units per group of four', function () {
    expect(allocateCheapestUnits([cheapestUnitPosition(1, 8, 8.90)], 4, 2))->toBe([1 => 4]);
});

test('zero and negative quantities are ignored', function () {
    $arPositionList = [
        cheapestUnitPosition(1, 3, 8.90),
        cheapestUnitPosition(2, 0, 8.90),
        cheapestUnitPosition(3, -2, 8.90),
    ];

    expect(allocateCheapestUnits($arPositionList))->toBe([1 => 1]);
});

test('an empty position list earns nothing', function () {
    expect(allocateCheapestUnits([]))->toBe([]);
});

test('a group size below two is rejected', function () {
    expect(fn() => allocateCheapestUnits([cheapestUnitPosition(1, 3, 8.90)], 1, 1))
        ->toThrow(InvalidArgumentException::class);
});

test('units per group below one is rejected', function () {
    expect(fn() => allocateCheapestUnits([cheapestUnitPosition(1, 3, 8.90)], 3, 0))
        ->toThrow(InvalidArgumentException::class);
});

test('units per group equal to the group size is rejected', function () {
    expect(fn() => allocateCheapestUnits([cheapestUnitPosition(1, 3, 8.90)], 3, 3))
        ->toThrow(InvalidArgumentException::class);
});
