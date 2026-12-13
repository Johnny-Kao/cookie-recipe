# MISP 3.0 vendor-domain lookup

Baseline: MISP/MISP `d9eb725624ce5e05c256d506f9f26888583ae6ee`, source blob `4fa5b9e8dcaa24fed6e17453f263dff7521b08dc`.
Candidate generated from the exact source by `vendor_domain_lookup.php`: replace the list with a key set, preserve empty-list fallback and ignore non-string values as the original strict comparison does. No shared cache or changes to parsing/suffix traversal.

[Research CI run 49175325551](https://github.com/Johnny-Kao/cookie-recipe/actions/runs/49175325551), tested commit `55a49c699e015519b4bdfa6db04e40a1fc98d1c9`: PHP 8.3.37 and 8.4.28 both PASS, 340 exact comparisons each. Includes membership, freetext, CSV, setter transitions, default fallback, duplicate and mixed-type lists, and batch output equality.

Median milliseconds over seven repetitions, 1,000 synthetic URLs per workload:

| Domain count | 8.3 lookup old/new | 8.3 freetext old/new | 8.4 lookup old/new | 8.4 freetext old/new |
|---|---|---|---|---|
| 2 | .269/.255 | 2.178/2.204 | .315/.312 | 2.484/2.453 |
| 100 | .889/.258 | 2.834/2.188 | .980/.314 | 3.148/2.442 |
| 500 | 3.143/.256 | 4.895/2.203 | 3.306/.319 | 5.554/2.520 |
| 1000 | 5.465/.264 | 7.462/2.230 | 6.165/.326 | 8.410/2.516 |

Setup cost increases; at 500 entries it is approximately 0.010–0.013 ms on these runners. Benchmarks exclude DB and HTTP overhead and use synthetic list sizes; production list size, memory overhead, and native upstream PHPUnit/full integration suite remain unverified. Do not infer whole-import speedup from parser-only results.

SS-2 selected because it reuses the existing TLD key-set pattern without changing read timing. SS-3 is retained due to request-local warninglist consistency questions; SS-1 retained due to loose-comparison equivalence concerns. Research-only; no fork/staging/upstream changes or PR.
