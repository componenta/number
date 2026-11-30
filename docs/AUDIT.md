# Initial implementation audit

## Scope

The package is independent of its eventual consumers. Decimal comparison, integral parity, divisibility, finite float normalization and percentage-floor algorithms were extracted from the pinned Filter revision in NOTICE.md. The public contract hides internal normalized tuples. Native arithmetic, parsing, ranges, sequences and numeric value operations were audited separately.

Important checks include signed integer boundaries, all eight rounding modes, enormous decimal exponents, invalid lexical input, exact versus approximate divisibility, short float round trips independent of PHP settings, bounded interpolation, signed quotient/remainder, range endpoints, lazy iteration, and validated serialization.

The expanded oracle uncovered a directed-rounding defect when the rounding step exceeded the operand's digit count but still fit the native integer range. The implementation now checks the step against the native range; a regression covers representable and unrepresentable powers of ten.

## Observed verification

Initial CI run: https://github.com/componenta/number/actions/runs/46293369762

- PHP 8.4.28 and 8.5.13: 87 Pest tests, 3,767 assertions on each version; syntax and Composer validation passed.
- 3,511 standalone checks per run under normal precision, modified serialize_precision, and disabled ini_get/ini_set, on both versions.
- All 11 PHPBench subjects ran successfully in smoke mode.
- Local PHP 8.4.24: 38,000 additional exact-oracle assertions after fixing directed rounding (decimal comparison/divisibility/parity/parsing, integer rounding, percentage floor).
- Local 99,943 finite binary64 samples: shortest-decimal fast and fallback representations round-trip and compare identically.
- Native integer oracle fixtures include 32- and 64-bit expectations; execution was on 64-bit PHP. 32-bit runtime verification is not claimed.

The extended oracle and float stress checks were local exploratory runs, not a coverage or mutation score. The committed regression and routine checks are reproducible in CI. PHPStan and mutation score still need to be verified.

## Local benchmark

PHP 8.4.24, 64-bit, CLI OPcache disabled, serialize_precision=-1, 20,000 operations per sample, median of seven samples. The runnable benchmark is tools/benchmark.php. The local source was reconstructed from the repository and compared using normalized source checksums. Numbers are environment-specific, not release performance guarantees.

| Operation | Median ns/op |
|---|---:|
| Native integer add (non-equivalent baseline) | 20.8 |
| Checked integer add | 74.8 |
| Parse decimal integer | 440.3 |
| Parse integral scientific notation | 1749.1 |
| Compare native integers | 119.1 |
| Compare exact decimal strings | 2759.0 |
| Compare float and decimal string | 3405.3 |
| Prepared decimal divisibility | 4935.8 |
| Prepared decimal range | 3123.1 |
| Floor percentage at native maximum | 641.5 |
| Value-object arithmetic | 309.1 |
| Iterate 100 integers (entire sequence) | 13898.0 |

Native integer fast paths are distinct from arbitrary-magnitude decimal paths. Direct PHP addition is not a correctness-equivalent baseline because it can silently promote to float. No relative speedup over the old libraries is asserted without a matched baseline benchmark.

## Remaining verification

Run the full PHPStan maximum-level analysis, coverage, mutation testing, and actual 32-bit runtime tests before asserting the corresponding quality targets. No consumers are changed and no version tag is published in this implementation.


## Follow-up correctness and performance audit

The follow-up audited the mathematical contracts and isolated precision-sensitive behavior, including native integer exponent parity, signed zero, directed rounding on subnormal binary64 values, overflowing decimal rounding, interpolation cancellation, and premature underflow of mapping fractions. Rounding of actual floats now explicitly uses their shortest round-trip decimal representation; this is a documented contract decision rather than a claim of exact equivalence with PHP's native round().

Confirmed fixes:
- Preserve integer exponent parity independently of float magnitude conversion.
- Share decimal rounding rules between checked integer and finite-float rounding, including all native rounding modes.
- Evaluate interpolation and mapping from the nearer endpoint and rescale subnormal mapping fractions.
- Reuse normalized range bounds during clamp and skip factorization when no factors of two or five are required.
- Make serialization and internal numerical invariants explicit to PHPStan, without suppressions.
- Add public-contract regressions for invalid serialization, signed values, parsing, range endpoints, approximate divisibility and native percentage boundaries.

Verified CI on commit 45a5f3b1fbb8a46a25050b65830e2e833547ff76:
https://github.com/componenta/number/actions/runs/46296111028

- PHP 8.4.28 and 8.5.13 tests passed; PHP 8.4 log reports 109 Pest tests and 4,028 assertions, plus 3,530 standalone checks in each of three precision configurations.
- PHPStan maximum level completed without errors.
- Local PHP 8.4.24: 38,000 independent oracle assertions and 15,992 independent decimal float-rounding vectors per precision configuration (normal, altered, restricted), with bitwise result comparison. The float rounding oracle is now reproducible with python3 tools/verify_float_rounding.py.
- Local focused warm benchmark: same runtime and subject inputs, 30,000 iterations, seven samples. Median clamp (decimal strings, prepared bounds) 7,193.6 to 3,517.0 ns/op; prepared divisibility 5,300.3 to 4,348.3 ns/op; coprime prepared divisibility 4,368.4 to 2,653.8 ns/op. These are local sequential before/after measurements, not environment-independent performance guarantees. No behavior change was observed by the independent regression checks.
- Additional benchmark subjects cover clamp, integer and float rounding, and finite interval mapping.

Coverage and mutation jobs have been configured as independent checks. Do not claim a coverage percentage or MSI >= 90 until the corresponding job reports a result. No consumer migrations or release tags are included.


## Second control audit

Baseline: e6f38c37ad53ea788d5c1d600f6d44b852c0ae15. The completed mutation job reported 76.05% (1,953 tested, 577 untested, 52 uncovered, 44 timeouts). The 90% requirement was not met. No mutation exclusions or lowered threshold were introduced.

Changes:
- Preserve small nonzero results in centered affine maps, preserve identity maps, and prevent premature rounding of subnormal relative-error allowances.
- Preserve exact floating-point fields (including signed zero) across PHP object serialization even under low serialize_precision. Legacy scalar payloads are accepted; all restored objects revalidate their invariants.
- Commit reproducible independent BigInt fixtures to the Pest suite: 475 decimal pairs, 944 integer-rounding cases and 473 percentage cases per integer width.
- Compare homogeneous finite native floats directly; use the equivalent fast path for all-float ranges. Mixed representations still use the decimal algorithms. Add independent shortest-decimal boundary vectors and separate benchmark subjects.

CI on c56a757e6ffb94a1e2bc41593145e19c22d8e812:
https://github.com/componenta/number/actions/runs/46297505598

PHP 8.4.28 and PHP 8.5.13 each passed 119 tests and 8,944 assertions, 3,530 standalone checks in each of three precision configurations, and 1,997 independent float-rounding checks in each configuration. Maximum-level PHPStan passed; line coverage was 96.9%. The mutation result for this revision was still pending at the time of this observation.

Local PHP 8.4.24, 64-bit: 299,583 comparisons/range operations checked against the prior canonical-decimal implementation with no discrepancies; 38,000 independent numeric-oracle assertions also passed after the float fast-path change. Focused sequential warm benchmark: identical native float inputs, seven samples of 20,000 operations each, median nanoseconds per operation:

| Operation | Previous | Native fast path |
|---|---:|---:|
| Native float comparison | 4039.2 | 209.8 |
| Native float range membership | 2465.0 | 214.7 |
| Native float range clamp | 2349.8 | 159.7 |

These local measurements include invocation overhead and are not absolute performance guarantees. The local source was reconstructed from fetched source and compared using normalized checksums; the remote CI remains authoritative for the committed package. No 32-bit PHP runtime verification, consumer migration, or release publication is claimed.


## Third control audit

The completed mutation run on 4cf264ea0b3b9ceae07470188a7ad88062b8e7c5 reported 80.31% (2,116 tested, 510 untested, 22 uncovered, 54 timeouts):
https://github.com/componenta/number/actions/runs/46297744426

This is an improvement over 76.05%, but remains below the required 90%. The threshold and mutation scope remain unchanged. Equivalent/performance-only mutations need separate review; no internal assertion or representation was exposed simply to kill mutations.

Further correctness findings: near an asymmetric affine zero crossing, endpoint-weighted binary64 arithmetic could erase a representable result or reverse its sign. Subnormal same-sign interpolation could also round twice. Added a bounded internal AffineFloat fallback: binary64 mantissas contain at most 53 bits, products at most 106 bits, and the aligned accumulator is bounded by the binary64 exponent range (about 4,300 bits). It calculates the exact rational affine result and rounds once, nearest-even. It is not a general arbitrary-precision public API. Ordinary float paths remain approximate; the fallback is limited to cancellation and subnormal results.

Verified at 178d9eedd96ca050bb086b53dc42da33a2cc3920:
https://github.com/componenta/number/actions/runs/46299015400

- PHP 8.4.28 and 8.5.13: 156 tests, 11,130 assertions on each.
- PHPStan maximum level: no errors; line coverage 97.4%; all 18 PHPBench subjects passed smoke mode.
- Local PHP 8.4.24: 15,000 exact cancellation maps, 11,000 broader exact internal affine cases, 6,174 subnormal public affine cases, and 30,000 reproducible public affine cancellation checks against Python Fraction. No bitwise discrepancies in these tested cases. The independent 38,000-check numeric regression also passed.
- Local percentage review: 40,180 exact rational reference calculations; no false overflow, loss of a representable nonzero result, or relative error above 1e-12 for normal expected results in these sampled cases. Approximate percentage operations are not guaranteed correctly rounded.
- Added reproducible tools/verify_affine.py, targeted public invalid-operand, mixed-range, sequence and native factorial/Fibonacci boundary tests, and separate benchmarks for the slow correctness fallback.

Focused local benchmark (PHP 8.4.24, 64-bit, median seven samples, varying inputs on ordinary paths; local reconstructed sources):

| Subject | Before affine fallback | Optimized fallback dispatch |
|---|---:|---:|
| Ordinary interpolation | 259.2 ns | 301.0 ns |
| Ordinary mapping | 690.9 ns | 659.6 ns |
| Symmetric midpoint | 225.1 ns | 207.2 ns |
| Cancellation lerp(-1,2,1/3) | 229.6 ns | 39,351.8 ns |
| Wide-exponent cancellation map | 643.8 ns | 220,243.3 ns |

The old cancellation results were not correctness-equivalent. The exact branch is deliberately more expensive. These are sequential environment-specific measurements, not throughput guarantees. No 32-bit execution or consumer migration has been performed. New full mutation results remain to be verified on the final revision.


## Fourth control audit: floating-point percentage boundaries

Targeted local PHP 8.4.24 testing against exact Python Fraction (147,000 operations near PHP_FLOAT_MAX, the smallest positive subnormals and PHP_FLOAT_MIN) found 672 classification errors in the prior percentage arithmetic: 228 false overflows in ratio(), 215 false overflows in of(), and 229 missed overflows in of(). After the fix all 147,000 classification checks passed. Another 9,492 sampled signed boundary cases matched the independently rounded binary64 result bit-for-bit (or the expected overflow).

Generalized the existing internal AffineFloat helper to Binary64Arithmetic and reused its bounded significand multiplication and correctly rounded quotient for percentage boundaries. Ordinary percentage operations retain their native arithmetic; exact work is dispatched only near the representable limits. No public API or consumer dependency was added. Reproducible signed boundary oracles and focused Pest regressions accompany this change. This is not a promise of correct rounding of every ordinary float operation.

The previously completed mutation score was 80.31%; the e8b5ebf mutation job was still running when these defects were identified. The MSI gate remains 90%, without exclusions. Actual 32-bit runtime checks remain outstanding.


## Fifth control audit: exact tolerance decisions

An independently generated set of 20,083 exact rational comparison cases over represented binary64 inputs found 3,808 incorrect decisions in the prior FloatMath::isApproximatelyEqual implementation at deliberately selected tolerance boundaries. For example the exact distance between 1.0 and -5e-324 exceeds 1.0, although the rounded subtraction equals 1.0.

The public predicate now compares the exact represented difference against max(absolute tolerance, maximum magnitude times relative tolerance). Distinct rounded thresholds can still be decided by native arithmetic because rounding is monotone. Equal rounded thresholds are resolved using the existing bounded binary64 arithmetic. This also replaces the separate subnormal relative-division workaround. The focused independent Fraction oracle passed all 20,083 cases after the fix, as did the previous 38,000 local numeric regression assertions. Added reproducible oracle commands and public regression tests. The last verified completed MSI remains below the 90% requirement.


## Sixth control audit: Euclidean distance and native text contracts

Local PHP 8.4.24 executed 15,343 targeted distance evaluations using the original nested hypot algorithm. Comparison against exact squared-distance overflow thresholds and independent integer subnormal rounding found 932 discrepancies (58 subnormal rounding errors and 874 overflow-classification errors). This is a deliberately concentrated boundary sample, not an estimate of the frequency in ordinary workloads.

The bounded binary64 arithmetic now calculates the exact squared distance from coordinate pairs, without rounding the differences, and rounds the square root once to nearest-even in sensitive boundary cases. Normal paths retain native hypot. Every coordinate is validated before arithmetic, so an earlier overflow cannot hide a later invalid coordinate. Local validation of the reconstructed numerical helper and dispatch against an independent Python Fraction/isqrt reference passed 19,600 bitwise/overflow checks, including nonzero coordinates and both dimensions. The repository includes reproducible oracles and public regression tests; remote CI verifies the committed sources.

Also fixed the Number string representation: integral floats rendered in reduced-precision fallback mode previously could be parsed back as int (or fail integer-range validation), contrary to a type-preserving round trip. The text now always has a float lexical marker for actual floats, preserves signed zero, and guarantees numeric type and represented value rather than identical text spelling across PHP settings. Corrected the immutable return contract to allow reuse of an unchanged object.

No consumer migrations. No reduction in the mutation gate or changes to decimal comparison, native integer arithmetic or approximate interior float semantics. The last fully completed mutation run is tracked separately from current test and coverage results.


## Cube-root accuracy

The native pow(abs(x),1/3) expression amplifies the representational error in the exponent for extreme magnitudes. A local PHP 8.4.24 comparison of 11,292 finite positive binary64 values (all nonzero powers of two and their immediate neighbors, plus independently generated finite random values) against a correctly rounded integer/rational cube-root oracle measured a worst observed error of 123 ULPs before scaling and 1 ULP after scaling. The scaled version matched the correctly rounded result in 9,837 cases rather than 70. Six individual cases that previously happened to round exactly became one ULP away; this remains within the documented approximate arithmetic contract. The improvement is not a universal correct-rounding guarantee for all libm implementations.

The implementation now normalizes the magnitude using a bounded exact power of two before pow and rescales its result. All 700 representable powers of eight produced the exact root in the local check. Regression tests cover both signs, signed zero and invalid arguments; the independent oracle runs in CI with a two-ULP acceptance limit on its deterministic sample.

Completed mutation run on e667b6698aa3a8fc68a2451052ef24c822d6db82: 80.79% (2,599 tested, 619 untested, 16 uncovered, 71 timeouts), below 90%. https://github.com/componenta/number/actions/runs/46300757646 . No exclusion or lowered gate is introduced.


## Seventh control audit: bounded approximate divisibility

The former approximate predicate used a rounded native quotient and accepted a reconstructed product as an alternative to its advertised bounded tolerance. This can accept a fractional exact quotient with error far above the tolerance; it can also reject an exact binary64 quotient if native round() changes an already integral large float. Examples: 27021597764222972.0 / 3 has an exact fractional remainder of 2/3; 31525197391593472.0 / 7 has exact quotient 2^52.

A deterministic local PHP 8.4.24 test of 8,336 float pairs against independent Python Fraction expectations found 1,574 approximate-decision discrepancies and zero exact-decimal discrepancies on the reconstructed prior implementation. After switching to exact cross-multiplied tolerance comparisons and avoiding round() for candidate selection, the same 8,336 pairs passed both predicates. Reused existing bounded binary64 arithmetic; the new reproducible oracle runs against the committed source in CI. The exact decimal predicate, finite divisor validation, round-trip-safe divisor conversion, and rejection of non-float approximate candidates remain unchanged.

Contract decision: the approximate predicate now enforces the documented bound on the exact represented quotient (including the 2^53 limit). This deliberately rejects formerly accepted rounded products beyond that tolerance; it is not byte-for-byte behavioral parity with the Filter approximation shortcut. No consumer is migrated. Ordinary exact decimal matches retain their existing fast path. The mutation gate remains at 90%.


## Eighth control audit: precision and native-width verification

Compared shortest round-trip decimal conversion in default and reduced serialize_precision modes using a local PHP 8.4.24 reconstruction of the current comparator and formatter (normalized source checksums matched the fetched revision). The targeted sample covered powers of two, decimal decades, adjacent finite binary64 bit patterns and seeded random values: 143,393 comparisons with zero numerical or binary round-trip disagreements. Added a reproducible public numeric-text oracle using byte-wise stepping, without relying on 64-bit integer bit-pattern casts.

Added the existing independent extended integer and decimal fixtures to the dependency-free runner. The official PHP 8.4.28 CLI image declares i386 support; the new native-32-bit CI job checks PHP_INT_SIZE === 4 and runs the dependency-free and Python reference oracles against that actual runtime. Until the job completes, 32-bit support is not asserted as verified. Mutation concurrency is now independent of ordinary CI, so an in-progress mutation run is allowed to finish after a new commit rather than repeatedly being cancelled. The full 90% mutation threshold is unchanged. No numerical algorithms, public signatures or consumer packages are changed in this verification commit.

## Ninth control audit: affine normal/subnormal transition

Baseline: `2478d919e2d189fa34fdd58043bf49f9d69e26fe`. The native affine dispatch previously recovered only when the rounded preliminary magnitude was strictly below PHP_FLOAT_MIN. Exact results rounding to the largest subnormal could be incorrectly returned as the smallest normal value. This affects centered mapping, general mapping, and same-sign/opposite-sign interpolation. The existing exact rational binary64 fallback is now selected for preliminary magnitudes at most twice PHP_FLOAT_MIN; endpoint, constant and identity selections are unchanged. The wider boundary guard is consistent with the percentage and distance recovery policies.

Local PHP 8.4.24 verification used reconstructed affine methods and the existing exact helper, with unrelated methods omitted. A deterministic independent Python Fraction sample of 7,206 targeted cases produced 962 mismatches before the change and zero after it. These are concentrated rounding-boundary cases, not a measure of ordinary failure frequency. Eight bitwise public regression vectors and expanded reproducible Fraction checks are included. This is not a claim of correct rounding for all interior floating-point arithmetic. Full committed-source Pest, PHPStan, coverage, mutation and native 32-bit results remain subject to CI. No consumers are migrated and no release is published.

## Tenth control audit: large native integer powers

Baseline: `6ac576e02f6f76e0f935ca32414356e8848fe1ff`. Native binary64 exponent conversion loses integer bits above 2^53. Even when the sign/parity was preserved, the prior magnitude calculation could overflow spuriously, lose a nonzero subnormal result or return an incorrect normal magnitude. The correction retains the full integer exponent, including PHP_INT_MIN, using bounded positive dyadic intervals and exponentiation by squaring. Rounding equal interval endpoints certifies the final binary64 result; the precision cap and midpoint fallback retain the approximate public power contract. Conservative exponent cutoffs prevent unbounded growth. The ordinary native path and public signatures remain unchanged.

Local PHP 8.4.24 comparison of reconstructed old and corrected magnitude methods with a reproducible independent directed Python Decimal ln/exp oracle: 2,777 targeted cases, 1,013 old bit mismatches (786 range-classification mismatches), zero corrected mismatches. This concentrated boundary sample is not a general frequency estimate or a universal proof of correct rounding. Added public FloatMath and Number regressions, overflow/underflow and native exponent limit tests, plus the independent oracle in CI. Full committed-source checks are subject to CI. No consumers changed and no release published.

## Eleventh control audit: integral power range boundaries

Baseline: `6d9d3f65a3334fc989a10797906ef3d51de28e2d`. Native libm pow can round a representable nonzero subnormal to zero even with small integral exponents. Five cases (exponents -7, 12, 13, -17 and 99) are independently verified with exact Python Fraction powers of the represented base. The same bounded interval algorithm now recovers near both binary64 range boundaries for native integer and integral float exponents; an integral float outside the native integer range is consumed by exact binary halving without narrowing. Nonintegral exponents and ordinary interior results retain native approximate arithmetic. The local reconstructed implementation passed 1,826 selected bitwise checks, including both exponent types, negative bases, exact ties and extreme float exponents. Added reproducible range-boundary oracles and public regressions. Full committed-source checks remain subject to CI. The bounded precision limitation remains documented. No consumer or release changes.

### Native 32-bit boundary follow-up

The first committed revision `cb416f91a0403e256813f3874f04d5ee0d3974ab` passed the 64-bit PHP 8.4 and 8.5 suites, PHPStan and coverage but its 32-bit oracle reported a mismatch for 2.0516677727099623e-26 raised to -12 (expected binary64 bits 7feffffffffffff9, observed 7fefffffffffffee). The result was outside the narrow 8-epsilon native dispatch guard. Locally the interval algorithm returns the independently verified expected bits for the represented operand 3a9965fea53d6e3d. The guard now conservatively includes the entire highest binary exponent binade, and the independent oracle transmits base and float exponent bits directly, eliminating decimal input conversion as a confounding variable. A fixed bitwise regression is included. Native 32-bit verification of this follow-up is required before reporting success.

## Twelfth control audit: long decimal conversion

Baseline: `fa1316dcc32d02a65705f822ab2b5110d75a8cde`. On PHP 8.4.24, native decimal conversion of a coefficient consisting of 1 followed by 20,000 zeros and e-20000 gives 10.0 rather than 1.0. Similarly, a long fractional coefficient with a compensating exponent can be shifted by several decimal places or spuriously overflow/underflow. The library accepted the complete lexeme but delegated conversion directly to PHP. Normalize long strings using the existing arbitrary decimal exponent representation, check representable decimal orders before narrowing, and convert a bounded scientific lexeme with at most 800 significant digits plus a sticky digit. Every binary64 rounding midpoint has fewer than 800 significant decimal digits, so the bounded representation preserves the side of each midpoint. Signed zeros, invalid lexemes and nonzero underflow retain their distinct contracts. Short ordinary inputs retain the existing path. The approximate Divisor path now uses the strict parser, so equivalent decimal spellings do not differ merely because of native exponent clamping.

Local PHP 8.4.24 differential testing of the reconstructed conversion with an independent Python Fraction oracle: 1,310 targeted cases, 481 native conversion mismatches before and zero after normalization (including exact midpoints, distant sticky digits, signed zero, overflow and subnormal rounding). These are targeted cases, not a general defect-frequency estimate. The committed independent oracle and public regressions run in CI, including on the actual 32-bit build. Previous revision fa1316d passed its native 32-bit check; this revision requires new verification. No consumer or release changes.

## Thirteenth control audit: independent native arithmetic contracts

Baseline: `10c69272bdfabaf92b89a55b9d6133a352651440`. All ordinary checks on the long-decimal correction passed, including actual 32-bit PHP. A separate local PHP 8.4.24 probe of 5,394 short decimal lexemes at exact binary64 midpoints reported no native conversion mismatch against Python Fraction. The latest completed mutation run at the time of inspection was 79.64%; the 90% gate remains unchanged.

The prior radix tests relied heavily on format/parse round trips, which cannot independently establish either operation's correctness. Added reproducible BigInt fixtures for all radices, signed native limits and adjacent overflow values, canonical and alternate lexemes, cross-radix conversion, GCD/LCM, integer powers, factorials and Fibonacci numbers on both integer widths. The same data is consumed by Pest and the dependency-free runner, with a CI reproducibility check. Added focused public regressions for invalid range operands, mixed-representation ordering above 2^53, signed-zero clamping, mixed serialized sequence fields and exact percentage identities. Some surviving mutation changes are behavior-equivalent (for example replacing a native fast path by its exact fallback); no implementation-detail assertions or mutation exclusions were added. No production algorithm, public signature, consumer or release was changed in this test-only pass. The new suite requires committed-source CI verification.

## Fourteenth control audit: half-integer power range boundaries

Baseline: `3e0ba52595718c797ce61df6613086992d1ef5e6`. CI on this baseline passed PHP 8.4/8.5, actual 32-bit PHP, PHPStan and coverage (224 Pest tests, 16,582 assertions, 97.2% line coverage). Mutation run 46307613889 reported 80.37% (3,033 tested, 723 untested, 38 uncovered, 82 timeout), below the unchanged 90% gate.

The native nonintegral pow path can misclassify a nonzero representable subnormal as zero even for half-integer exponents. A local PHP 8.4.24 probe of 1,188 targeted underflow/overflow cases found four such errors, for exponents -8.5, -1.5, 1.5 and 71.5. Independent Fraction comparisons against the squared rounding midpoints establish the classification. An expanded 1,782-case bitwise check against an integer-isqrt/Fraction oracle found four discrepancies in native pow and zero in the locally reconstructed corrected helper. Reuse directed integral-power intervals and round a rational square root without narrowing or rounding the intermediate power; the distance helper retains its unit-denominator path. The existing precision cap remains, ordinary and other fractional powers remain approximate, and no claim of universal correct rounding is made. Added public Pest regressions and an independent oracle in both native-width CI paths. Complete repository verification of the committed change is subject to CI. No consumer changes or release publication.

### Public contract mutation follow-up

Reviewed surviving mutations from run 46307613889. Added focused tests of default rounding and relative tolerance, signed-zero powers including zero exponents, finite rounding at decimal precision -308, extreme precision, same-sign interpolation in both directions, and four independent Fraction cancellation vectors with fractional endpoints. These cover observable behavior, not branch selection or private representation. No mutation exclusions, threshold changes or production-code changes. The new tests require CI verification; no improved mutation score is asserted until a completed run.

## Fifteenth control audit: general fractional power range boundaries

Baseline: `1516bd02e6c7e79801dc8d011c8844d9b2f4ecc3`. Ordinary CI on that revision passed PHP 8.4/8.5, real 32-bit PHP, PHPStan and coverage (255 Pest tests, 16,680 assertions, 97.1% coverage). A local PHP 8.4.24 probe of the native pow operation compared 4,998 independently certified boundary cases with Decimal ln/exp interval bounds; 12 returned zero rather than the smallest positive subnormal. Six exact power-of-two midpoint cases initially unresolved by the transcendental oracle were classified separately by their exact dyadic exponent. The failures include quarter-integer exponents and arbitrary represented fractions. Reuse the bounded dyadic interval algorithm for every positive-base nonintegral exponent in the existing sensitive range; extract the exact exponent significand, use directed integer-square-root bounds before integral exponentiation and retain the specialized half-integer path. Ordinary interior powers remain approximate and the 1024-bit cap remains unchanged. The locally reconstructed numerical kernel passed 530 bitwise checks, including all 12 native failures and exact power-of-two identities/ties (13 native mismatches, zero corrected mismatches in that sample). The local sample took about 10 seconds including ordinary-path checks; this fallback is substantially more expensive than native pow. Full committed-source CI verification, including native 32-bit, is required. Regression tests and independent Decimal oracle use exact bit-pattern inputs. No public signature, consumer, release or mutation-gate changes.


## Sixteenth control audit: exact represented arithmetic

Baseline: `2229b551d79490cab82f20ab14443783f9b1c133`. Local PHP 8.4.24 evaluation of the former lerp expression on (-1, 2, 0.3333341) returned bits 3ec34b365f3c0000 versus the independent Fraction result 3ec34b365f3a0000 (131072 ULPs). Conversion of native 9007199254740993 before subtracting 9007199254740992.0 returned zero instead of one. Five implementation commits replace ordinary approximate affine, percentage and distance paths with exact final rounding, preserve lossy native integer bits in Number, and certify cube roots by exact cubed midpoint comparisons. The former scaled cube-root approximation disagreed with an independent integer/Fraction oracle in 288 of 2055 local inputs; the disagreements are not a population estimate. Native estimates now only accelerate the proven root bracket. Correct rounding changes some previously approximate bit patterns and can cost more CPU; public signatures and integer-only overflow rules are unchanged. The Number mixed remainder may round to the divisor magnitude at an unrepresentable exact remainder. General powers retain the bounded interval/approximate contract, including the precision cap; no universal correct-rounding guarantee is claimed for powers.

Committed-source tests, PHPStan, 32-bit PHP, and coverage on `16d6ab13e1350390aa5ad50a17746b780f4f0276` passed (349 Pest tests, 16942 assertions, 96.1% coverage). The subsequent `d76281aa627e8ea446c926dc540b66885d6229c8` passed coverage (371 tests, 17000 assertions, 96.8%), PHPStan, PHP 8.5 and actual 32-bit independent checks at the time of inspection. The baseline mutation run 46317209583 completed at 80.37% (3172 tested, 750 untested, 45 uncovered, 83 timeouts); the 90% gate is unchanged. A reproducible independent BigInt mixed fixture is now checked in Pest and in both native-width CI paths. The deterministic ordinary power sample establishes a regression target rather than a global error bound. New committed-source checks and mutation results are required; no consumers migrated or release published.


## Follow-up to external review of d3ac66a

The review supplied by the user reports about 740,000 differential cases with zero arithmetic discrepancies. This is attributed to the supplied external report, not claimed as a rerun by the maintainers. The review identified documented decimal/native equality differences, quadratic divisibility cost, cumulative sequence rounding, CI mutation failures/cancellations, distribution hygiene, and the division-by-zero exception base class. The subsequent development changes separate native object equality from decimal validation, bound decimal divisibility strings by default, round sequence terms from exact dyadic state, and use a normal library domain exception. These changes intentionally alter selected previously documented behavior; the new contracts and explicit compatibility paths are in README and CHANGELOG. No stable release is published. The previous `adb9998` ordinary jobs were successful; mutation was canceled at the 20-minute job limit. The new workflow retains the 90% mutation gate and permits 45 minutes. All new verification results must be read from the committed-source workflow rather than inferred from this note.


## Further control: divisibility work and native boundaries

Baseline `14d7870`. Divisibility now rejects negative normalized scale differences, handles equal scales without factoring, and uses exact decimal limb block division for factor extraction. This does not remove quadratic worst-case behavior; the existing configurable byte limit is unchanged. A local PHP 8.4.24 isolated factorization comparison against Python integers passed 6,000 cases using both limb configurations (32-bit arithmetic constraints emulated locally; actual 32-bit PHP is checked in CI). For 2^100000, the isolated old factor loop took 1,655 ms and the new loop took 204 ms on that environment. These are kernel measurements, not a public API or production latency guarantee. A new reproducible public benchmark is available as `python3 tools/benchmark_divisibility.py --exponent 100000`; a deterministic BigInt fixture checks 315 decimal divisibility cases, including equal scales, block limits and huge exponents. All ordinary CI jobs on `58f06da` passed, including actual 32-bit PHP. Mutation remains unverified. An isolated reconstruction of the unchanged Percentage::floorOf implementation was checked against 60,040 exact rational inputs at each of two serialize_precision settings, with zero discrepancies. The new compact native-boundary fixture preserves independently recomputable cases for Pest and the standalone verifier. This is not a claim of a complete local repository run.


## Shortest-decimal fallback and signed-zero control

Baseline `6a45a61` completed mutation testing at 80.86% (3544 tested, 807 untested, 53 uncovered, 89 timeouts); the 90% gate remains unchanged. Constant maps with opposite signed-zero targets previously treated distinct source distances rounded to the same binary64 value as an exact tie. A positive minimum subnormal between -PHP_FLOAT_MAX and PHP_FLOAT_MAX reproduced the wrong sign in the isolated old expression. The corrected comparison uses the exact sign of 2*x-min-max when rounded distances tie. All ordinary jobs on `e56e0cf` passed.

Shortest-decimal formatting under non-default serialize_precision needs a second decimal candidate only at asymmetric normal binary64 cells (powers of two above PHP_FLOAT_MIN) when the first decimal is below the value. A local comparison of the original source (Git blob 39a57d141582a7cb3376e081f38692a5119f3e0f) and the simplified candidate against independent Python repr and exact binary64 round trips passed 47,252 inputs each under both reduced serialize_precision and disabled ini_get/ini_set: 94,504 comparisons per implementation. On the isolated formatter probe, the old path took 1.40–1.45 seconds per sample and the simplified path 0.74–0.82 seconds. These are not end-to-end package benchmarks. A deliberately removed adjacent-candidate check disagreed with the independent shortest-decimal oracle; focused public regressions preserve that behavior. No tests, mutation classes, or thresholds were excluded. Full repository verification uses CI.

## Aggregate control audit and exact product batching

Baseline `8a5729e` introduced exact single-pass aggregation. The local PHP 8.4.24 verification used the complete aggregate and unsigned-binary source files (Git blob hashes verified), the exact required methods of the remaining arithmetic classes (method hashes checked), and the committed independent Fraction oracle. It passed 22,335 typed/bitwise/exception comparisons before and after the product optimization. An additional 22,335 comparisons with emulated 32-bit limits and limb widths passed on the 64-bit interpreter; this is not an actual 32-bit PHP execution. The CI jobs now run the standalone aggregate verifier and the independent oracle on native PHP 8.4, 8.5 and linux/386 PHP. They also require explicit mismatches for ten selected aggregate faults, including loss of pending factors, signed zero, exact default budget boundaries and double rounding of means. All ten fault probes passed locally without counting crashes, warnings or timeouts. Neither these probes nor emulation establish the full Pest mutation score.

The product now accumulates exact positive odd native coefficients in a bounded integer batch and merges them into the binary string before any native overflow. The remaining batch is flushed before the final resource check. The actual inclusive 65,536-bit limit and the next larger coefficient are checked using finite-result examples. Native-width arithmetic remains exact; zero/sign tracking, complete validation, source exception propagation and the existing coefficient-budget policy are retained. For 1,000 / 5,000 / 10,000 / 42,000 factors of three the local median timings (three runs, milliseconds) changed from 7.536 / 158.287 / 629.299 / 10369.553 to 0.572 / 6.360 / 21.686 / 316.006. These measurements exercise the overflowing product path using generators, not a universal performance guarantee. Added targeted Pest regressions and strict signed-zero assertions in the other affected public contract tests. Full committed-source Pest, PHPStan, actual i386, coverage and mutation results remain subject to completed CI. No public signatures, resource thresholds, mutation gates, consumers or releases were changed.

### Aggregate native-width follow-up

On the source of `72d379d`, PHP 8.4.24 (64-bit) passed 110,335 independent aggregate comparisons with 10,000 seeded samples and all ten selected fault-injection probes. A separate local long-sequence sample passed 20,518 comparisons. The new reproducible long-sequence generator passed 36,335 checks (2,000 short and 1,000 long samples, including compensated nonzero products); the long sample is now part of CI. Added 19 independent public contract witnesses shared by Pest, the standalone verifier and native-width survivor replay, including the 64-bit coefficient boundary reached through wide binary64 factors on i386, split-exponent carry and overflow midpoints. The witnesses passed locally on 64-bit PHP. Two additional targeted i386 faults (loss of pending or wide factors) produced numerical mismatches under emulated native-width branching; their actual i386 results require CI. The complete aggregate mutation sources are now retained for i386 replay with the same manifest validation as other numerical kernels. No production code, exception policy, mutation threshold or release changed. Local checks still use the verified aggregate source and selected arithmetic methods, not a full checkout; full committed-source CI remains required.

Completed ordinary CI on `c622e33` (run 46533784957): PHP 8.4.28 and 8.5.13 passed all 672 Pest tests with 90,474 assertions; PHPStan and package hygiene passed. Total line coverage was 97.0%, with NumericAggregate at 90.0%. The actual PHP 8.4.28 i386 job passed 6,535 independent aggregate comparisons and 12/12 selected fault probes; both 64-bit jobs passed 23,735 aggregate comparisons and 10/10 probes. The full mutation shards were still pending at inspection. Coverage showed the ordinary 64-bit mid-iteration budget exhaustion branch was not exercised; added longer bounded input sequences that force exhaustion before later float, zero, invalid input and source exception cases (23 shared native-width contract witnesses now pass locally). The 32-bit-only coefficient branches are executed by the actual i386 checks; no reflection tests, production visibility changes or coverage exclusions were added for practically unreachable native item count limits. The local recheck also passed 16,836 exact unsigned-binary comparisons against Python integers, 69,904 decimal-rounding comparisons across all eight modes, and 66,840 shortest-decimal comparisons with CPython under three precision configurations. These additional kernel checks used the exact verified Git blob contents. No production algorithms or numerical contracts changed.

Control of `6d54787` (CI run 46534336446): both PHP 8.4.28 and 8.5.13 passed all 672 Pest tests with 90,478 assertions, PHPStan and package hygiene passed, and real i386 passed all 6,535 independent aggregate comparisons and 12/12 selected fault probes. Overall line coverage was 97.2%, with NumericAggregate at 93.3%; the remaining uncovered aggregate lines are native-count limits, its private constructor and the i386-only wide-coefficient branch. Both 64-bit jobs passed 23,735 aggregate comparisons and 10/10 selected fault probes. Mutation shards were still pending. Added exhaustive typed lists of length zero through three (7,320 operation comparisons), plus independently computed coefficient budgets immediately below, at and above the exact width, with operand permutations, signed zero, and exponent scaling. The expanded local Fraction oracle passed 38,151 checks (2,000 short, 100 long and 1,000 boundary samples), all ten selected 64-bit faults were detected, and 34 shared aggregate witnesses passed, including fail-fast invalid operands and original source-exception identity. The oracle now rejects an out-of-range integer instead of silently narrowing it; a malformed out-of-range input was confirmed to fail. Local tests used the verified NumericAggregate source and the required arithmetic methods, not a complete checkout; native i386 and full Pest verification of these new test changes require CI. No production code, exception policy, mutation threshold, coverage exclusions or releases changed.

### Exact native accumulation of integral float inputs

Ordinary CI on `16efe49` (run 46535620121) passed PHP 8.4.28 and 8.5.13 (672 Pest tests, 90,489 assertions, total line coverage 97.2%, aggregate coverage 93.3%), PHPStan, distribution checks and real i386. The 64-bit jobs passed 32,455 independent aggregate comparisons each and 10/10 selected fault probes; i386 passed 15,311 comparisons and 12/12 probes. Full mutation shards remained queued at inspection.

The native accumulator now accepts exactly integral, in-range binary64 operands without losing their original type flag, and resumes native accumulation when the exact sum cancels to zero. The lower bound is inclusive and the positive bound exclusive, both represented exactly. The original operands are preserved on native overflow. No fractional operand is narrowed, and the mean count is independent of the accumulator. Before modifying the algorithm, the expanded shared contract witnesses passed on the old implementation; after optimization all 53 witnesses and 93,551 independent typed/bitwise/exception comparisons passed on local PHP 8.4.24 (64-bit). A separate emulation of 32-bit native ranges and limb widths on that 64-bit interpreter passed all 53 witnesses and 48,511 comparisons; this is not native i386 execution. Five new selected numerical faults were detected in addition to the ten prior 64-bit probes. The source of NumericAggregate and the new scripts was verified by Git blob hashes; the local environment used the necessary arithmetic methods, not a complete checkout with Pest and PHPStan. CI must verify the committed changes on the actual runtimes.

A local benchmark using 100,000 generated terms, median of three runs, measured summation before/after in milliseconds: ordinary integers 15.901/14.575, a leading float zero 119.091/12.808, integral floats 268.597/21.931, prior exact fractional cancellation 112.551/12.807, prior integer overflow and cancellation 123.221/14.757, and fractional floats 273.912/261.742. Corresponding mean results matched bitwise. These are isolated workload timings, not guaranteed application speedups. A reproducible benchmark verifies both native types and expected result bits. Public signatures, rounding semantics, resource limits and the 90% mutation gates remain unchanged.

### PHP 8.5 aggregate fault diagnostics

Ordinary CI on `b1fcc75` (run 46537016335) passed PHP 8.4.28 (672 Pest tests, 90,508 assertions), real i386 (19,311 independent aggregate comparisons and 17/17 selected faults), PHPStan and distribution checks. Line coverage was 97.2% overall, 93.5% for NumericAggregate. The PHP 8.5.13 job passed all 48,455 independent aggregate comparisons but stopped in the intentionally modified source: explicit out-of-range float-to-int casts now emit E_WARNING (https://www.php.net/manual/en/language.types.integer.php). The correct implementation did not emit that warning. The fault harness now distinguishes a precisely located out-of-range cast warning from a numerical mismatch, checks the row, mutated source path, cast line, diagnostic severity and message, and still rejects arbitrary warnings, failures and timeouts. Both the unmodified and restored runs must report the complete expected check count with no diagnostics. Four Python regression tests cover the classifier, including the observed PHP 8.5 diagnostic and negative cases. Local PHP 8.4.24 passed all 48,455 independent comparisons and all 15 selected faults as numerical mismatches; the new classifier tests passed. Local testing used the verified aggregate source and the required arithmetic methods rather than a complete checkout. Actual PHP 8.5 confirmation of the revised harness requires CI. No production code, numerical policy, coverage exclusion or mutation threshold changed. The full mutation jobs remained queued at inspection.
