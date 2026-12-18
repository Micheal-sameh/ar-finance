---
name: performance
description: "Slow pages, requests and queries: measure, find the bottleneck, fix it."
steps:
  - fix
topics:
  - performance
  - slow
  - slowness
  - loading
  - load time
  - speed
  - latency
  - timeout
  - n+1
  - queries
  - memory
---

# Fixing a slow page or request

1. Find the code path first: map the URL or page from the work item to its route, controller/handler and the view or
   component it renders. Ignore the host name; the path (for example `/dashboard/admin/exam-results/89`) is what
   matters.
2. Measure before changing anything: count the queries and their time for that request (query log, Debugbar,
   Telescope, `DB::listen`, or the ORM's logging) and note the response size. Say the before numbers in the report.
3. Fix the biggest cost, usually one of:
   - N+1 queries: eager load the relations the view uses (`with()`, `load()`, `include`), including nested ones.
   - Loading too much: select only needed columns, paginate or chunk large lists, aggregate in SQL (`withCount`,
     `sum`, `groupBy`) instead of in a loop in the application.
   - Missing indexes on columns in WHERE / JOIN / ORDER BY of the slow query (add them in a new migration).
   - Heavy page props or payloads: send only what the page renders; defer or lazy-load secondary data.
   - Repeated expensive work: compute once per request; cache only results that are expensive and safe to cache,
     with a clear invalidation.
4. Keep behaviour identical: same data, same order, same permissions.
5. Measure again and report before → after (queries, time). Add a test that guards the fix when practical, for
   example asserting the query count of the endpoint.
