# Byte / Filter integration and parser candidate checkpoint

The parser candidate `f755511b56f0fe4543e8f7a76fd88e328feffaf1` is three commits ahead of Number `f85018fa449e40fd8f2af54c6e3175d7b4bb58ae`. The only changed production file is `src/NumberParser.php`; the only changed test file is `tests/ParserTest.php`. Both consumers pin the same candidate. No package is published or merged into main.

## Verified consumer runs

| Consumer | Revision | Evidence |
| --- | --- | --- |
| Byte | [edbf9ee](https://github.com/componenta/byte/commit/edbf9eebdc58d31ee58e8a7e921af8ae3a338c3f) | [CI](https://github.com/componenta/byte/actions/runs/48844596952): 130 Byte tests, 783 Number tests, PHPStan MAX; [rational oracle](https://github.com/componenta/byte/actions/runs/48844596930): 251,426 cases without mismatches on PHP 8.4/8.5 and native i386 |
| Filter | [eba3499](https://github.com/componenta/filter/commit/eba349902e4c1eeb7baabf9abcac3b49e579ddd6) | [Tests](https://github.com/componenta/filter/actions/runs/48845778070): PHP 8.4 603 passed / 3 skipped, PHP 8.5 606 passed; normal/random/reverse order; [differential](https://github.com/componenta/filter/actions/runs/48845778022): 24,942 comparisons per PHP version, no differences; [Iterator integration](https://github.com/componenta/filter/actions/runs/48845778481) passed |

Filter's [mutation audit](https://github.com/componenta/filter/actions/runs/48845778047) verified 1,410 / 1,551 detections (90.91%) on PHP 8.4 and 1,421 / 1,551 (91.62%) on PHP 8.5. Ten timeouts per runtime were not counted as detections.

## Open Number acceptance work

The [original full mutation workflow](https://github.com/componenta/number/actions/runs/48805793271) has ten completed mutation shards and the final UnsignedBinary shard in progress. This is evidence for its own revision only, not for the parser candidate. The existing global 90% gates and 32-bit survivor replay remain required. Do not combine reports from different source revisions or dependency locks.

The candidate-only workflow runs the existing validated mutation reporter with a singleton NumberParser partition. It preserves complete mutation counts, compiler-rejection and worker-outcome evidence, and excludes timeouts, compiler rejections and unverified outcomes from its verified detection count. It also executes the existing parser contracts and selected independent parser fault probes. Its score is diagnostic for this file, not a replacement for the global gate. The source and test trees are unchanged by this workflow-only checkpoint.

Byte's [paired benchmarks](https://github.com/componenta/byte/actions/runs/48844596956) confirm incremental improvements with the same Number source in both workers. The residual SI parsing overhead against the original baseline is still open; avoid adding duplicate arithmetic to remove it. No performance threshold or release criterion has been relaxed.

## Completed full audit and parser-specific follow-up

The original full mutation audit [48805793271](https://github.com/componenta/number/actions/runs/48805793271) completed all eleven shards and all native-32-bit survivor-replay jobs. The aggregate gate failed: Pest score 83.27%, verified detections 82.70%, both below 90%. The report is for the original Number revision, not the parser candidate. The separate [parser candidate audit](https://github.com/componenta/number/actions/runs/48847931454) produced 466 mutations: 342 detected, 98 untested, 26 uncovered, zero timeouts, compiler rejections and unverified detections (73.39% verified).

The next test-only change addresses observable contracts at the existing NumberParser public seam: identity scaling and lexical result type, malformed scale factors, non-coercion of nonnumeric integer inputs, signed zero including long nonzero underflow, exact integer boundary promotion, general integer-factor rounding, and a binary64 normal/subnormal boundary where rounding before multiplication gives an incorrect result. Selected bit-pattern expectations were checked against Python Fraction converted to binary64, not generated from Number. Equivalent changes in optimization dispatch, numeric casts or redundant guards are not grounds for implementation-coupled tests. Production source, acceptance thresholds, and the published package remain unchanged. New test and mutation outcomes are pending; do not infer a new score from this coverage proposal.

## Parser follow-up and shared native arithmetic audit

The [repeat parser audit](https://github.com/componenta/number/actions/runs/48849645839) on `5e3498502c085d4b9dc0d6ae10c219acf8f4a713` passed all 805 Number tests / 92,612 assertions and five selected independent parser fault probes. The exact same 466 generated NumberParser mutations now include 378 verified detections (81.12%), 88 untested, zero uncovered, zero timeout, zero compiler rejections and zero unverified detections. This is +36 detections and +7.73 percentage points versus the previous candidate audit. It is not a global score, and the 90% global acceptance gate remains unchanged.

The full baseline audit identified NativeMath at 152 verified detections of 223 mutations (68.16%). The next test-only slice uses the existing public NativeMath seam: mixed subtraction, original-integer quotient rounding, all mixed integral product/quotient operand positions and representation modes, fractional result representation, finite operand and signed-zero-divisor rejection, decimal scaling at zero and the exact binary64 power-of-ten boundary, and default whole-value rounding. The selected quotient and decimal-power bit patterns were computed independently using Python Fraction and binary64 encoding. No private methods or branch-selection assumptions are tested. The existing diagnostic workflow now executes complete singleton mutation partitions for NumberParser and NativeMath in separate jobs, without changing the validated global mutation reporter. The old full baseline audit and these new per-file measurements must not be combined into a global score. Production sources, existing tests, dependency pins, and release criteria remain unchanged. Candidate mutation results for the new tests are pending.

## Exact product quotient follow-up

The [candidate contract run](https://github.com/componenta/number/actions/runs/48851170284) reached mutation execution after passing the baseline contract and reporter steps in both jobs. Its final mutation scores were not yet available when this follow-up was prepared.

The next test-only slice checks the public NativeMath product quotient contract independently of intermediate arithmetic: 13 represented-float vectors (including six ordinary double-rounding witnesses, recoverable overflow/underflow and signed subnormal ties), four odd native integer mixed-operand vectors, both signs of true final overflow, nonfinite operands in both positions of all five binary operations, and two decimal-power rounding witnesses. The numerical bit patterns were computed locally with Python Fraction and binary64 encoding, including comparisons with naive intermediate rounding. Each applicable product quotient vector runs under omitted, explicit checked and integer-preferred modes. Expectations cover result representation as well as value. The large-native-integer cases are restricted to actual 64-bit runtimes. No production code, existing tests, dependency pins, mutation reporter or acceptance thresholds changed. Full runtime and mutation outcomes for the new tests require CI.

## NativeMath mutation follow-up: observable differences vs. equivalent dispatch

The [completed candidate audit](https://github.com/componenta/number/actions/runs/48851170284) at `14bb9a8628da61bf6d6315b76b0c883fb6476737` passed 820 tests / 92,682 assertions. NativeMath detected 193 of 223 generated mutations (86.55% verified), up from 152 (68.16%); 29 remain untested, one timed out, none are uncovered, and no compiler rejection or unverified detection was credited. NumberParser retained 378 / 466 verified detections (81.12%). The later [exact-product-quotient run](https://github.com/componenta/number/actions/runs/48852058282) was still executing mutations in both jobs when inspected; its contract preflight passed. These per-file scores are not a refreshed global result.

This slice adds public contract witnesses for fractional and nonfinite mixed division, final division overflow, negative zero in division, positive/negative single-step decimal scaling, and sign-preserving underflow of nonzero fractional operands. Expected values and binary64 representations were independently checked with Python Fraction; the exact ratio of one to the least positive binary64 overflows. No new behavior is prescribed beyond the existing NativeMath contract.

Static survivor review (using the completed NativeMath report):

- The mixed-division integer-only guard can admit invalid floating operands if changed from AND to OR; test observable error classes and result representations rather than guard selection.
- The negative-extreme-exponent sign check must distinguish a positive fraction below one from a negative value; the incremented zero threshold is not equivalent. Test the actual signed zero.
- Changing positive-exponent dispatch from greater than zero to greater than one can misroute exponent one; verify the exact scaled value and representation.
- Some threshold mutations are mathematically equivalent on the reachable domain: exponent zero exits earlier, the nonzero sign check cannot distinguish strict vs. inclusive zero comparisons, and the native integer precision check rejects the same exactly representable boundary integers if its magnitude threshold moves one unit inward. These observations are not classified as verified kills, and the raw mutation denominator and 90% gates are unchanged.
- Dispatch changes that merely select the general exact kernel instead of an optimized path require a separate equivalence/performance review. Do not write tests asserting private branch selection or count such mutations as detected.

Production code and existing tests are unchanged. Full test and mutation outcomes for the added witnesses remain pending.
