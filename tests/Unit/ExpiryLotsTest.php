<?php

use App\Services\Admin\Accounting\ExpiryLots;

function move(int $id, string $type, int $quantity, ?string $expiry = null, ?int $line = null): array
{
    return ['id' => $id, 'type' => $type, 'quantity' => $quantity, 'expiry_date' => $expiry, 'purchase_line_id' => $line];
}

/** [[date, quantity], ...] */
function shelf(array ...$movements): array
{
    return array_map(fn (array $lot) => [$lot['expiry_date'], $lot['quantity']], ExpiryLots::fromMovements($movements));
}

test('the soonest date ships first', function () {
    expect(shelf(
        move(1, 'PURCHASE_IN', 5, '2028-01-01'),
        move(2, 'PURCHASE_IN', 5, '2027-03-01'),
        move(3, 'SALE_OUT', -2),
    ))->toBe([['2027-03-01', 3], ['2028-01-01', 5]]);
});

test('a later delivery with an earlier date is not eaten by sales that happened before it arrived', function () {
    expect(shelf(
        move(1, 'PURCHASE_IN', 5, '2028-01-01'),
        move(2, 'SALE_OUT', -5),
        move(3, 'PURCHASE_IN', 5, '2027-01-01'),
    ))->toBe([['2027-01-01', 5]]);
});

test('units with no date leave first and are listed last', function () {
    expect(shelf(
        move(1, 'PURCHASE_IN', 3, '2027-01-01'),
        move(2, 'OPENING_STOCK', 4),
        move(3, 'ADJUSTMENT', -5),
    ))->toBe([['2027-01-01', 2]]);

    expect(shelf(
        move(1, 'OPENING_STOCK', 4),
        move(2, 'PURCHASE_IN', 3, '2027-01-01'),
    ))->toBe([['2027-01-01', 3], [null, 4]]);
});

test('a returned sale goes back to the date it came from', function () {
    expect(shelf(
        move(1, 'PURCHASE_IN', 2, '2027-01-01'),
        move(2, 'PURCHASE_IN', 2, '2028-01-01'),
        move(3, 'SALE_OUT', -3),
        move(4, 'SALE_RETURN', 2),
    ))->toBe([['2027-01-01', 1], ['2028-01-01', 2]]);
});

test('a returned item that never came off the shelf keeps the date on the return', function () {
    expect(shelf(move(1, 'SALE_RETURN', 1, '2027-05-01')))->toBe([['2027-05-01', 1]])
        ->and(shelf(move(1, 'SALE_RETURN', 1)))->toBe([[null, 1]]);
});

test('a voided purchase never existed', function () {
    expect(shelf(
        move(1, 'PURCHASE_IN', 5, '2028-01-01', 10),
        move(2, 'PURCHASE_IN', 5, '2027-01-01', 11),
        move(3, 'SALE_OUT', -2),
        move(4, 'PURCHASE_VOID', -5, null, 11),
    ))->toBe([['2028-01-01', 3]]);
});

test('each lot names the receipt it came from', function () {
    $lots = ExpiryLots::fromMovements([move(7, 'ORDER_RELEASE', 1, '2027-01-01'), move(9, 'ORDER_LEFTOVER', 2, '2027-02-01')]);

    expect(array_column($lots, 'movement_id'))->toBe([7, 9]);
});
