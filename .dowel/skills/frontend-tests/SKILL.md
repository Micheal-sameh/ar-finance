---
name: frontend-tests
description: Add Vitest / Testing Library tests and Playwright smoke tests.
steps:
  - fix
topics:
  - frontend tests
  - vitest
  - jest
  - playwright
  - e2e
  - testing library
paths:
  - "**/*.test.ts"
  - "**/*.test.tsx"
  - e2e/**
---

# Frontend tests

- Components and hooks: Vitest + Testing Library. Test what the user sees (roles, labels, text), not implementation
  details. One file per component, next to it or under `__tests__`.
- Main flows (login, the core page): a few Playwright smoke tests; reuse existing helpers and fixtures in `e2e/`.
- If the runner is not installed, add it with the project's package manager and a `test` script, then one example
  test that passes.
- Run only the tests you added while iterating.
