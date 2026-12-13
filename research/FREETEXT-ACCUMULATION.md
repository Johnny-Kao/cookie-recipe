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
