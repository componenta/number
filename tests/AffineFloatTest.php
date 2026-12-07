<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;

use function Componenta\Number\Tests\Support\guardedArithmeticCall;

require_once __DIR__.'/Support/ArithmeticCompletion.php';

it('does not erase small affine results when asymmetric intervals cross zero', function (): void {
    // Even with wide intermediate exponents, these small examples must finish.
    guardedArithmeticCall(function (): void {
        $source = 2.0 ** 900;
        $target = 2.0 ** 800;
        foreach ([1.0, -1.0, 2.0 ** -100, -(2.0 ** -100)] as $value) {
            $expected = $value * 2.0 ** -100;
            expect(F::map($value, -$source, 2.0 * $source, -$target, 2.0 * $target))->toBe($expected)
                ->and(F::map($value, -$source, 2.0 * $source, $target, -2.0 * $target))->toBe(-$expected);
        }
        expect(pack('E', F::map(0.0, -$source, 2.0 * $source, -$target, 2.0 * $target)))->toBe(pack('E', 0.0));
    });
});

it('matches independently rounded rational results near an affine zero crossing', function (string $operation, array $operands, string $expected): void {
    // Expected binary64 bytes computed independently with Python Fraction
    // over the exact represented operands, not the PHP implementation.
    $value = guardedArithmeticCall(fn () => F::$operation(...array_map('floatval', $operands)));
    expect(bin2hex(pack('E',$value)))->toBe($expected);
})->with([
    ['lerp',['-1.0','2.0','0.33333333333333326'],'bcb0000000000000'],
    ['lerp',['-1.0','2.0','0.3333333333333333'],'bc90000000000000'],
    ['lerp',['-1.0','2.0','0.33333333333333337'],'3ca0000000000000'],
    ['lerp',['-3.0','7.0','0.29999999999999993'],'bcc8000000000000'],
    ['lerp',['-3.0','7.0','0.3'],'bca0000000000000'],
    ['lerp',['-3.0','7.0','0.30000000000000004'],'3cc0000000000000'],
    ['lerp',['-8.452712498170644e+270','7.5075168288047e+255','0.999999999999999'],'f4e0000000000024'],
    ['lerp',['-8.452712498170644e+270','7.5075168288047e+255','0.9999999999999991'],'f1f0000000000000'],
    ['lerp',['-8.452712498170644e+270','7.5075168288047e+255','0.9999999999999992'],'74dfffffffffffc8'],
    ['lerp',['-8.900295434028806e-308','4.450147717014403e-308','0.6666666666666665'],'8000000000000004'],
    ['lerp',['-8.900295434028806e-308','4.450147717014403e-308','0.6666666666666666'],'8000000000000001'],
    ['lerp',['-8.900295434028806e-308','4.450147717014403e-308','0.6666666666666667'],'0000000000000002'],
    ['lerp',['-1e-323','2e-323','0.33333333333333326'],'8000000000000000'],
    ['lerp',['-1e-323','2e-323','0.3333333333333333'],'8000000000000000'],
    ['lerp',['-1e-323','2e-323','0.33333333333333337'],'0000000000000000'],
    ['lerp',['-1e+300','1e-300','0.9999999999999999'],'fae7e43c8800759c'],
    ['map',['9.899188637294222e-146','8.008332380732404e-146','1.1011457023507055e-145','-3.029745722639739e+191','1.78220336625867e+191'],'6470000000000000'],
    ['map',['9.89918863729422e-146','8.008332380732404e-146','1.1011457023507055e-145','-3.029745722639739e+191','1.78220336625867e+191'],'e48c000000000000'],
    ['map',['9.899188637294223e-146','8.008332380732404e-146','1.1011457023507055e-145','-3.029745722639739e+191','1.78220336625867e+191'],'6496000000000000'],
    ['map',['2.780529385113647e+24','-6.044629098073146e+23','3.6267774588438875e+24','-2.596148429267414e+33','6.490371073168535e+32'],'c382492492492492'],
    ['map',['2.7805293851136464e+24','-6.044629098073146e+23','3.6267774588438875e+24','-2.596148429267414e+33','6.490371073168535e+32'],'c3a0000000000000'],
    ['map',['2.7805293851136474e+24','-6.044629098073146e+23','3.6267774588438875e+24','-2.596148429267414e+33','6.490371073168535e+32'],'438b6db6db6db6db'],
    ['map',['4.226356249085322e+269','-5.282945311356652e+270','4.226356249085322e+270','-3.2458415992975273e+273','2.163894399531685e+273'],'751c71c71c71c71c'],
    ['map',['4.2263562490853216e+269','-5.282945311356652e+270','4.226356249085322e+270','-3.2458415992975273e+273','2.163894399531685e+273'],'f525555555555555'],
    ['map',['4.226356249085323e+269','-5.282945311356652e+270','4.226356249085322e+270','-3.2458415992975273e+273','2.163894399531685e+273'],'7538e38e38e38e39'],
    ['map',['2.439183313924586e+279','5.67251933470834e+278','5.67251933470834e+279','-6.444009747207789e-243','1.1130562290631636e-242'],'8a45555555555555'],
    ['map',['2.4391833139245856e+279','5.67251933470834e+278','5.67251933470834e+279','-6.444009747207789e-243','1.1130562290631636e-242'],'8a70000000000000'],
    ['map',['2.4391833139245866e+279','5.67251933470834e+278','5.67251933470834e+279','-6.444009747207789e-243','1.1130562290631636e-242'],'0a65555555555555'],
    ['map',['6.136742632656199e-259','2.926754178651418e-259','8.780262535954255e-259','-4.795047560890954e-277','3.9488626972043147e-277'],'030c71c71c71c71c'],
    ['map',['6.136742632656198e-259','2.926754178651418e-259','8.780262535954255e-259','-4.795047560890954e-277','3.9488626972043147e-277'],'835aaaaaaaaaaaab'],
    ['map',['6.1367426326562e-259','2.926754178651418e-259','8.780262535954255e-259','-4.795047560890954e-277','3.9488626972043147e-277'],'035c71c71c71c71c'],
]);


it('rounds subnormal affine results once to nearest-even', function (): void {
    $unit = 5e-324;
    // All operands are exact multiples of the smallest positive binary64.
    // Independent integer quotient/remainder gives the nearest-even unit,
    // including the sign of a rounded nonzero value that becomes zero.
    foreach (range(-5,5) as $a) {
        foreach (range(-5,5) as $b) {
            foreach (range(1,7) as $eighths) {
                $numerator = $a*(8-$eighths)+$b*$eighths;
                $magnitude = abs($numerator);
                $whole = intdiv($magnitude,8);
                $remainder = $magnitude % 8;
                if ($remainder > 4 || ($remainder === 4 && $whole % 2 === 1)) {
                    ++$whole;
                }
                $expected = $numerator < 0 ? -($whole*$unit) : $whole*$unit;
                $start = $a*$unit;
                $end = $b*$unit;
                $position = $eighths/8.0;
                $bits = pack('E',$expected);
                expect(pack('E',F::lerp($start,$end,$position)))->toBe($bits)
                    ->and(pack('E',F::map($position,0,1,$start,$end)))->toBe($bits);
            }
        }
    }
});

it('preserves direct endpoint and constant selection even at subnormal scales', function (): void {
    $unit = 5e-324;
    expect(pack('E',F::lerp(-0.0,$unit,0.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',F::lerp($unit,-0.0,1.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',F::lerp(-0.0,-0.0,0.25)))->toBe(pack('E',-0.0))
        ->and(F::lerp($unit,$unit,0.5))->toBe($unit)
        ->and(F::map(0.5,0,1,$unit,$unit))->toBe($unit)
        ->and(F::map(0.75,-1,1,-2*$unit,2*$unit))->toBe(2*$unit)
        ->and(pack('E', F::map(0.25,-1,1,-2*$unit,2*$unit)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::map(-0.25,-1,1,-2*$unit,2*$unit)))->toBe(pack('E', -0.0));
});

it('recovers exact affine rounding on both sides of the normal-subnormal boundary', function (string $operation, array $operands, string $expected): void {
    // Independent Fraction oracle: these rounded intermediates were normal
    // although the correctly rounded results were the largest subnormals.
    $result = F::$operation(...array_map('floatval', $operands));
    expect(bin2hex(pack('E', $result)))->toBe($expected);
})->with([
    ['map', ['7.657673597247725e-308', '-1.801611691787795', '1.801611691787795', '-0.5234904606039548', '0.5234904606039548'], '000fffffffffffff'],
    ['map', ['7.657673597247725e-308', '-1.801611691787795', '1.801611691787795', '0.5234904606039548', '-0.5234904606039548'], '800fffffffffffff'],
    ['lerp', ['-1.0261671746481435e-308', '3.453566168814738e-308', '0.7257666436552004'], '000fffffffffffff'],
    ['lerp', ['1.0261671746481435e-308', '-3.453566168814738e-308', '0.7257666436552004'], '800fffffffffffff'],
    ['map', ['1.309225701598896', '0.0', '1.9167312344067107', '-7.35375260981753e-309', '3.5987783446696347e-308'], '000fffffffffffff'],
    ['map', ['1.309225701598896', '0.0', '1.9167312344067107', '7.35375260981753e-309', '-3.5987783446696347e-308'], '800fffffffffffff'],
    ['lerp', ['1.141757827844791e-308', '5.921871064479804e-308', '0.22662978407285944'], '000fffffffffffff'],
    ['lerp', ['-1.141757827844791e-308', '-5.921871064479804e-308', '0.22662978407285944'], '800fffffffffffff'],
]);
