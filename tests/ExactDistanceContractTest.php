<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;

it('rounds the exact norm of represented coordinate differences once in ordinary ranges', function (
    string $method, array $coordinates, string $expected
): void {
    // The expected bits come from a high-precision Decimal square root
    // of the exact Fraction sum of squared coordinate differences.
    expect(bin2hex(pack('E', F::$method(...$coordinates))))->toBe($expected);
})->with([
    ['distance2D', [-97.98876750482164, -31.38868371199071, 80.66269265636586, 47.888244256826], '40686e705024de35'],
    ['distance2D', [70.36408632002971, -45.639476027294656, 25.460314648071105, 54.915095969615464], '405b8804180c59d7'],
    ['distance2D', [51.131105041436115, -17.98960004949619, -58.2241726930256, -55.14602157876354], '405cdfb3da9c9144'],
    ['distance2D', [-87.48807900052158, 59.30271939287951, -74.00021001298936, -88.19969528850062], '406283c514930e9f'],
    ['distance2D', [61.94752522577184, -70.39865864047452, 75.57543128293958, 81.84042027015204], '40631b215d87b463'],
    ['distance3D', [68.0190721055192, 30.766482794410138, 5.9997935144776875, 81.2213717134025, -20.481135650906054, -12.67508990762532], '404c0f43a1936a36'],
    ['distance3D', [-66.16823274266429, -85.07414680411802, -60.80714846755391, 87.22196163642712, 12.730114450152087, -13.187138217355354], '40678185bcebbe13'],
    ['distance3D', [67.85865740769935, 19.455062745647723, -60.53552268902451, 79.07815893623274, 79.50036278461616, 16.43376962264051], '405890d27efe0471'],
    ['distance3D', [-21.114137783737362, -70.2779358093479, 63.32712209347949, -10.070668539881652, 60.117709507281006, 78.75253617209779], '406078973081c7ba'],
    ['distance3D', [34.19886422769903, -98.73856409453911, 10.281822077245465, 54.13210995052384, -34.749338556620984, 60.967359771119675], '405501e57c4cb5e5'],
]);

it('preserves coordinate ordering and one-axis norms in every dimension', function (): void {
    expect(F::distance2D(1.0, 5.0, 4.0, 5.0))->toBe(3.0)
        ->and(F::distance2D(1.0, 5.0, 1.0, 2.0))->toBe(3.0)
        ->and(F::distance3D(1.0, 2.0, 3.0, 1.0, 5.0, 7.0))->toBe(5.0)
        ->and(F::distance3D(1.0, 2.0, 3.0, 4.0, 2.0, 7.0))->toBe(5.0)
        ->and(F::distance3D(1.0, 2.0, 3.0, 4.0, 6.0, 3.0))->toBe(5.0)
        ->and(F::distance3D(4.0, 6.0, 3.0, 1.0, 2.0, 3.0))->toBe(5.0)
        ->and(pack('E', F::distance3D(-0.0, -0.0, 0.0, 0.0, 0.0, -0.0)))->toBe(pack('E', 0.0));
});

it('rounds exact two and three dimensional distance midpoints to the even neighbor', function (): void {
    // 3k, 4k, 5k and k, 2k, 2k, 3k are exact integer identities.
    // All coordinates are representable; the odd hypotenuses lie exactly
    // halfway between binary64 integers at spacing two.
    expect(bin2hex(pack('E', F::distance2D(0.0, 0.0, 6000000000000003.0, 8000000000000004.0))))->toBe('4341c37937e08002')
        ->and(bin2hex(pack('E', F::distance2D(0.0, 0.0, 6000000000000009.0, 8000000000000012.0))))->toBe('4341c37937e08008')
        ->and(bin2hex(pack('E', F::distance3D(0.0, 0.0, 0.0, 4000000000000001.0, 8000000000000002.0, 8000000000000002.0))))->toBe('434550f7dca70002')
        ->and(bin2hex(pack('E', F::distance3D(0.0, 0.0, 0.0, 4000000000000003.0, 8000000000000006.0, 8000000000000006.0))))->toBe('434550f7dca70004');
});
