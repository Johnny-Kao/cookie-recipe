# Warninglist initialization, MISP 3.0

Pinned upstream d9eb725624ce5e05c256d506f9f26888583ae6ee.
[GC 49175786405](https://github.com/Johnny-Kao/cookie-recipe/actions/runs/49175786405), tested commit dd9b9851fea775069a632e7534b181b3c70e007b. Initial run 49175733654 failed due to missing JsonTool dependency in isolated harness; fixed by loading pinned upstream JsonTool, not by altering production logic.

Exact handleModuleResult, fetchTLDLists and fetchSecurityVendorDomains methods, actual ComplexTypeTool; fixture substitutes CakePHP lookup and entry retrieval with SQLite in-memory queries. PHP 8.3.37 and 8.4.28: 7 stable fixtures per version pass, 7 benchmark repetitions per workload agree exactly. Both versions demonstrate changed results when list content changes mid-call and changed error behavior if a later read fails. CI success means expected negative controls were detected, not that candidate is equivalent.

| Rows | Metadata finds before/after | Entry retrievals before/after (fixture) | PHP 8.3 median ms before/after | PHP 8.4 median ms before/after |
|---|---|---|---|---|
| 1 | 2/2 | 2/2 | .015/.015 | .037/.035 |
| 10 | 20/2 | 20/2 | .143/.052 | .282/.092 |
| 100 | 200/2 | 200/2 | 1.774/.736 | 3.211/1.135 |
| 500 | 1000/2 | 1000/2 | 17.810/12.589 | 28.543/17.945 |

Actual Warninglist::getWarninglistEntries uses Redis sMembers with database fallback; fixture entry SQL counts are not production SQL counts. No real Redis, CakePHP integration, MySQL or HTTP timings. Mid-call change is an injected deterministic fixture, not proof of frequency in deployments.

Decision: park lazy initialization, not eligible for strict-equivalence promotion unless upstream explicitly accepts per-call snapshot and changed failure semantics. No staging or upstream changes.
