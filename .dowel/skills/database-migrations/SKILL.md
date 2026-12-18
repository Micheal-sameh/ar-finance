---
name: database-migrations
description: "Schema changes: safe migrations, indexes and foreign keys."
steps:
  - fix
topics:
  - database
  - migration
  - migrations
  - index
  - indexes
  - foreign key
  - schema
  - n+1
paths:
  - database/**
  - migrations/**
  - prisma/**
---

# Database changes

- New migration for every change; never edit a migration that may have run in production.
- Index every foreign key and every column used in WHERE / ORDER BY of frequent queries.
- Foreign keys with an explicit `onDelete` behaviour; nullable only when the domain allows it.
- Large tables: add columns nullable or with a default, backfill in batches, then tighten.
- Fix N+1 queries by eager loading, not by caching.
- Write the `down` migration so it can be rolled back.
