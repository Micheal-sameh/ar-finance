---
name: security-fix
description: "Fix security findings: injection, XSS, secrets, auth and mass assignment."
steps:
  - fix
topics:
  - security
  - xss
  - sql injection
  - csrf
  - secret
  - secrets
  - mass assignment
  - vulnerability
---

# Fixing a security finding

1. Reproduce the risk from the finding: which input reaches which sink (query, HTML, shell, file path).
2. Fix at the boundary, not by escaping later:
   - SQL: bound parameters or the query builder; never interpolate input into raw SQL, ORDER BY or column names
     (use an allow-list for those).
   - HTML: rely on the framework's escaping; remove `dangerouslySetInnerHTML` / `{!! !!}` or sanitize with an
     allow-list sanitizer.
   - Secrets: move them to environment variables, add the key name to the example env file, and say in the summary
     that the leaked value must be rotated (removing it from the code does not un-leak it).
   - Mass assignment: list `$fillable` (or validated DTO fields) instead of `$guarded = []`.
   - Authorization: check permissions server-side (policy, guard, middleware), never only in the UI.
3. Add a test that sends the malicious input and asserts it is rejected or neutralised.
4. Keep the change minimal; do not refactor unrelated code.
