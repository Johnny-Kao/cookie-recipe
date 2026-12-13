# Galaxy tag lookup, MISP 3.0

Pinned baseline d9eb725624ce5e05c256d506f9f26888583ae6ee, controller blob 0fef15a04ec3e91f6dc5a0de2ee052e50ae8ba92.
[GC 49175730753](https://github.com/Johnny-Kao/cookie-recipe/actions/runs/49175730753), tested commit fe8d056a6fc6d0a5e3893742874b2e19c6177b4c.

PHP 8.3.37 and 8.4.28: guarded candidate 520 cases per PHP version passed, naive array_flip candidate differed on 5 of 8 edge fixtures per version. Ordinary canonical galaxy names match both approaches. Guarded candidate falls back to original loose comparison for numeric/non-string cluster entries or non-string needles. Exact output includes retained tag keys, order and payload.

Median ms, PHP 8.3 (includes set construction):

| Clusters | Tags | Baseline | Naive | Guarded |
|---|---|---|---|---|
| 20000 | 10 | .107 | .151 | .594 |
| 20000 | 100 | 1.172 | .163 | .586 |
| 20000 | 1000 | 18.422 | .520 | 1.184 |
| 50000 | 10 | .694 | .951 | 2.518 |
| 50000 | 100 | 6.994 | .957 | 2.532 |
| 50000 | 1000 | 86.072 | 1.163 | 2.832 |

PHP 8.4, 50000 clusters/1000 tags: 85.035/1.427/2.829 ms. Small pages regress due to the cost of set construction. Larger workloads benefit; production distribution, memory, DB and HTTP costs are unmeasured. Exact extracted block, not full endpoint. Research only; do not promote the naive patch. Guarded option needs a simpler low-workload strategy or evidence of representative benefit before promotion.
