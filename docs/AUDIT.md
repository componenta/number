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
