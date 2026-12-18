---
name: laravel-backend
description: Laravel controllers, services, validation and policies.
steps:
  - fix
topics:
  - backend
  - controller
  - controllers
  - validation
  - form request
  - service
  - policy
  - laravel
paths:
  - app/**/*.php
  - routes/**/*.php
---

# Laravel backend changes

- Thin controllers: validate with a FormRequest (`php artisan make:request`), call one service/action method,
  return a response. Business rules live in `app/Services` or `app/Actions`, not in controllers.
- Authorization through policies (`$this->authorize()` or the `can` middleware), not inline role checks.
- Queries: eager-load relations used in loops (`with()`), paginate lists, never `::all()` on large tables.
- Follow the existing naming and folder conventions; register new classes the way neighbours are registered.
- Run `./vendor/bin/pint` and `./vendor/bin/phpstan analyse` on the files you changed, and the feature tests for the
  routes you touched.
