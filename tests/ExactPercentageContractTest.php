<?php

declare(strict_types=1);

use Componenta\Number\Percentage;
use Componenta\Number\Exception\NumberOverflowException;

it('rounds represented percentage operands only at the final result', function (string $method, float $a, float $b, string $expected): void {
    // Independent Fraction oracle, not native PHP percentage arithmetic.
    expect(bin2hex(pack('E', Percentage::$method($a, $b))))->toBe($expected);
})->with([
    ['of', -961.112337688347, -746.9148251055302, '40bc0ab0c6f98448'],
    ['of', -171.72928755322857, -485.473961961751, '408a0d9b99600003'],
    ['of', 306.3007440435872, -552.4672824668919, 'c09a70d87866a9d8'],
    ['of', -391.1118084816652, 518.674866399338, 'c09fb26504891add'],
    ['of', -609.7457067475835, 370.65495081575773, 'c0a1a81af4de4550'],
    ['of', -461.23259647485474, -558.4607133438544, '40a41f9b0ef3a65e'],
    ['of', 63.85088276557917, -579.3615866971861, 'c0771ed6fd24e6b3'],
    ['of', 130.87370400650912, -3.507239703047162, 'c0125c373fb6d3c8'],
    ['ratio', 998.6839138357986, -673.1794815629094, 'c0628b4e287dc205'],
    ['ratio', 731.7156196600297, -701.7807351309323, 'c05a10fef313f463'],
    ['ratio', 669.4753031827199, -258.4392715561032, 'c07030ba5e33922d'],
    ['ratio', 507.363932456926, -494.1395280040788, 'c059ab47aa1eb80b'],
    ['ratio', -825.1792606747692, 474.4760371786317, 'c065bd3dc54f9618'],
    ['ratio', 870.6410672436118, -96.02456519177531, 'c08c557c7467ed1a'],
    ['ratio', -813.9082538387008, 224.96629994279965, 'c0769ca8b6ed839f'],
    ['ratio', 283.53406055242476, -295.6430690611786, 'c057f9de14ffef5a'],
]);

it('rejects a true percentage ratio overflow even when a spurious product is finite', function (): void {
    expect(fn () => Percentage::ratio(1e307, 1e-307))->toThrow(NumberOverflowException::class)
        ->and(fn () => Percentage::ratio(-1e307, 1e-307))->toThrow(NumberOverflowException::class)
        ->and(fn () => Percentage::ratio(1e307, -1e-307))->toThrow(NumberOverflowException::class);
});
