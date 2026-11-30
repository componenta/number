<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\FloatMath;
use Componenta\Number\IntegerMath;
use Componenta\Number\Number;
use Componenta\Number\Percentage;

it('exposes division by zero as an ordinary library exception in each numeric API', function (): void {
    foreach ([
        fn () => IntegerMath::divide(1, 0),
        fn () => IntegerMath::floorDiv(1, 0),
        fn () => IntegerMath::ceilDiv(1, 0),
        fn () => IntegerMath::remainder(1, 0),
        fn () => IntegerMath::modulo(1, 0),
        fn () => FloatMath::divide(1.0, -0.0),
        fn () => FloatMath::remainder(1.0, 0.0),
        fn () => FloatMath::power(0.0, -1),
        fn () => (new Number(1))->divide(0),
        fn () => (new Number(1))->integerDivide(0),
        fn () => (new Number(1))->remainder(0),
        fn () => (new Number(1))->modulo(0),
        fn () => Percentage::ratio(1.0, 0.0),
    ] as $operation) {
        $caught = null;
        try {
            $operation();
        } catch (\Exception $exception) {
            $caught = $exception;
        }
        expect($caught)->toBeInstanceOf(NumberDivisionByZeroException::class)
            ->and($caught)->toBeInstanceOf(NumberExceptionInterface::class)
            ->and($caught)->toBeInstanceOf(\DomainException::class);
    }
});
