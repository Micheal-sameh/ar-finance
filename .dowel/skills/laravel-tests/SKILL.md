---
name: laravel-tests
description: Write Laravel feature and unit tests (PHPUnit / Pest) for a change.
steps:
  - fix
topics:
  - test
  - tests
  - coverage
  - phpunit
  - pest
  - regression
paths:
  - tests/**/*.php
---

# Laravel tests

- Feature test per route: happy path, validation error (422), unauthenticated (401/redirect), forbidden (403).
- Use `RefreshDatabase` and model factories; never depend on seeded data or test order.
- Name tests after behaviour (`test_guest_cannot_enroll_in_paid_course`).
- Put the test next to its neighbours (`tests/Feature/<Area>/`); run only that file while iterating:
  `php artisan test tests/Feature/<Area>/<Name>Test.php`.
