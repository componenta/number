# Development and verification

Run the development commands from the repository root with PHP 8.4 or 8.5, Composer, Python 3 and Node.js. Coverage and mutation testing require Xdebug or another supported coverage driver.

## Routine checks

```sh
composer install
composer test
composer test:standalone
composer test:aggregate
composer analyse
composer style
composer coverage
composer mutate
composer bench
composer bench:standalone
```

The style command checks a lightweight baseline (strict types, line endings, indentation, final newline and trailing whitespace), not full PSR-12. CI checks the distribution archive retains runtime sources, licenses and public documentation and excludes development files.

## Independent numerical oracles

The Python standard-library and JavaScript BigInt oracles compare exact arithmetic or directed transcendental bounds with typed and bitwise PHP results. Generated fixtures are reproducible; CI regenerates them and checks for differences.

| Area | Entry points |
|---|---|
| Aggregation | `python3 tools/verify_aggregate_oracle.py`, `php tools/verify_aggregate.php` |
| Native and mixed arithmetic | `php tools/verify.php`, `php tools/verify_mixed.php`, `php tools/verify_binary64_basic.php`, `php tools/verify_dyadic.php`, `php tools/verify_dyadic_boundaries.php` |
| Parsing and decimal representation | `php tools/verify_precision.php`, `python3 tools/verify_shortest_decimal.py`, `python3 tools/verify_long_decimals.py`, `php tools/verify_long_decimal_boundaries.php` |
| Rounding and comparison | `python3 tools/verify_float_rounding.py`, `python3 tools/verify_tolerance.py`, `python3 tools/verify_divisibility.py` |
| Affine, distance and percentage | `python3 tools/verify_affine.py`, `python3 tools/verify_distance.py`, `python3 tools/verify_percentage_boundaries.py`, `php tools/verify_percentage_floor.php` |
| Powers and roots | `python3 tools/verify_cbrt.py`, `python3 tools/verify_power.py`, `python3 tools/verify_power_interior.py`, `python3 tools/verify_power_midpoints.py`, `python3 tools/verify_power_boundaries.py`, `python3 tools/verify_half_power.py`, `python3 tools/verify_fractional_power.py`, `python3 tools/generate_power_near_one_oracle.py --check` |
| Ranges and sequences | `php tools/verify_intervals.php` |

CI executes these contracts on actual PHP 8.4/8.5 and on a separate linux/386 PHP CLI container that asserts PHP_INT_SIZE is 4. The midpoint probe targets adjacent exponents around exact binary64 rounding midpoints and checks both FloatMath and Number bitwise. It also reruns the same cases with the precision-cap fallback deliberately guarded, verifying the exact preloaded source. These are regression targets, not proofs that every bounded interval resolves. The workflow at `.github/workflows/quality.yml` is the authoritative list of checks.

## Mutation testing

CI partitions every PHP source file, shares one Composer dependency lock and requires matching runtime/plugin metadata. It validates the complete captured mutation manifest against Pest counts, including survivor identities, duplicate occurrences, modified source fingerprints and timeout diagnostics. Zero generated mutations are permitted only for unchanged reviewed empty declarations.

Locally, `composer mutate` runs the same validated 64-bit shard and aggregation pipeline, requiring stable source/test/tool inputs and retaining reports in the printed temporary directory. Ensure that `php` on PATH is the intended 64-bit interpreter. Composer's ordinary process timeout is disabled for this long-running command. Both local and CI summaries include per-file status counts and detection scores from executed tests.

The global gate requires at least 90% on both the official Pest score and the independent score. The independent score divides detections confirmed by executed tests by all generated occurrences. A confirmed detection includes an actual PHPUnit failure, an error, or a PHP warning in the package that fails the suite, with the loaded mutation checked by SHA-256. PHP lint confirms compiler rejections. Mutation shards use a bounded FIFO queue, and results are revision-specific.

Native linux/386 replay separately exercises survivors of the unsigned binary, unsigned decimal, dyadic and aggregate kernels in network-disabled containers. It verifies the loaded class and exact source digest, and distinguishes mathematical mismatches from execution errors and timeouts. Replay never changes either 64-bit Pest score.

Selected numerical fault checks are independent of Pest:

- `python3 tools/verify_aggregate_mutations.py`: aggregate arithmetic and budget faults, including precisely located PHP 8.5 out-of-range integer cast diagnostics.
- `python3 tools/verify_kernel_mutations.py`: arithmetic kernel faults, including a bounded-operation termination guard when PCNTL is available.
- `python3 tools/verify_parser_mutations.py` and `python3 tools/verify_policy_mutations.py`: parser and divisibility policy faults, exercised on both native integer widths using isolated copies within the checkout.

These probes require specific contract failures; generic warnings, crashes or timeouts are not counted as numerical mismatches. The arithmetic completion deadline is a test-only guard, not a public latency guarantee.

## Benchmarks

```sh
composer bench
composer bench:standalone
php tools/benchmark_aggregate.php
php tools/benchmark_aggregate_sum.php
python3 tools/benchmark_divisibility.py --default-budget
python3 tools/benchmark_divisibility.py --exponent 30000
```

Aggregate benchmarks verify expected native types, bits or exceptions, including finite compensated products at the inclusive 65,536-bit limit. The bounded divisibility benchmark exercises dense exact division, its nondivisible neighbor, full-length factor extraction and oversized input rejection using the actual default budget; the exponent mode uses trusted unlimited strings. Both bounded workloads run in the native-width CI jobs. Treat timings as workload-specific measurements, not guaranteed application latency.

For detailed historical results, see [AUDIT.md](AUDIT.md).
