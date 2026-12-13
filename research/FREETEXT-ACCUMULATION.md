# MISP 3.0 freetext accumulation (SS-4)

Baseline: MISP/MISP d9eb725624ce5e05c256d506f9f26888583ae6ee, Event.php blob e2ab26e025fdeca1a5d9a228ab6cab0efc9b6580. [GC 49176739456](https://github.com/Johnny-Kao/cookie-recipe/actions/runs/49176739456), tested commit b7758b5af0e4513c8a1d0f5a6fc942aebd966672.

Original handleModuleResult repeatedly merges the cumulative freetext array and normalizes all accumulated results on each freetext input. Candidate appends fresh results and performs existing normalization once before final merge, preserving order, keys, type maps and last processed freetext comment (including a nonempty input yielding no new result). Does not change warninglist initialization or reads. For n rows yielding one result each, cumulative normalization visits fall from n(n+1)/2 to n; this is not a claim about whole-method complexity for arbitrary input.

PHP 8.3.37 and 8.4.28: 213 exact-equivalence fixtures per version passed, including 200 randomized cases, deterministic mid-call warninglist update and late read failure, mixed types, empty values, JSON, duplicate values and comment transitions. Output, error, metadata read count, entry retrieval count, model init count and ordered fixture lookup trace agree. No PHP warnings in reviewed logs.

Seven repetitions per synthetic workload, median ms, actual extracted Event and Warninglist methods and ComplexTypeTool with in-memory SQLite fixture replacing CakePHP/Redis data access:

| Rows | PHP 8.3 before/after | PHP 8.4 before/after | Metadata finds both |
|---|---|---|---|
| 1 | .026456/.026261 | .027071/.026660 | 2 |
| 10 | .240964/.224380 | .211207/.203445 | 20 |
| 100 | 2.799470/2.240824 | 2.586922/1.966841 | 200 |
| 500 | 25.348727/11.020059 | 26.748191/10.137333 | 1000 |
| 2000 | 327.472678/46.621240 | 373.378284/41.025978 | 4000 |

Research priority: strong candidate for large multi-row module results; simpler in scope than SS-3, though more source lines than SS-2. Small workloads nearly neutral. Full CakePHP integration, actual Redis/MySQL, realistic row-count distribution, memory and upstream PHPUnit remain unverified. Cannot directly compare speedups across different workloads (SS-2 benchmarks parser; SS-4 benchmarks extracted module method). No staging or upstream writes.

## GC2 — extended validation

[GC2 49177249453](https://github.com/Johnny-Kao/cookie-recipe/actions/runs/49177249453), tested commit 050603f631ff8d6ddffe9fbe5b4d220f612660fd. Both PHP 8.3.37 and 8.4.28 jobs succeeded, 246 exact-equivalence cases each, plus nine extended workloads and seven repeated benchmark comparisons per workload. No PHP warnings in reviewed logs. Exact output/error/ordered fixture lookup trace preserved.

| Workload | PHP 8.3 old/new ms | PHP 8.4 old/new ms | Peak incremental bytes old/new (both versions) |
|---|---|---|---|
| 1 row, 2000 IOC | 6.458/6.720 | 3.627/3.630 | 1720896/1720896 |
| 1 row, 10000 IOC | 34.308/33.978 | 18.283/19.115 | 8670272/8670272 |
| 250 rows x 8 IOC | 78.734/14.287 | 44.794/6.808 | 2356816/2322944 |
| 1000 rows x 8 IOC | 1146.224/58.689 | 693.422/30.814 | 9382864/9250688 |
| Duplicate | 283.235/36.831 | 157.000/16.949 | 4132704/4096384 |
| Mixed | 50.363/17.378 | 23.358/7.411 | 3301264/3301264 |
| Empty results mixed | 335.610/62.809 | 170.153/28.455 | 5603960/5585920 |
| Typed only | 1.573/1.566 | .907/.909 | 2202328/2202416 |
| 5000 rows | 3792.290/162.141 | 2227.498/77.937 | 16375160/16240128 |

Single-row large cases show modest timing variation (up to roughly 4.6% regression in these medians); no substantial memory regression observed. Measurements are PHP incremental peak usage, not process RSS. SQLite fixture is not a production CakePHP/Redis/MySQL deployment. Upstream native PHPUnit and full integration remain unexecuted. Research GC2 PASS; eligible for staging preparation subject to normal promotion checks. No upstream changes.
