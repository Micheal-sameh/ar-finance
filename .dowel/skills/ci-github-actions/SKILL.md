---
name: ci-github-actions
description: "Fix failing CI: GitHub Actions jobs, workflow files, and builds that pass locally but fail in CI."
steps:
  - fix
topics:
  - ci
  - github actions
  - github action
  - workflow
  - workflows
  - pipeline
  - failing ci
  - check run
  - composer install
  - npm ci
paths:
  - .github/workflows/**
---

# Fixing failing CI

1. Read the failed job's log first (`gh run view <run-id> --log-failed`, or the log in the task). Find the first
   real error, not the last line: later failures are usually fallout.
2. Reproduce it locally with the same command and, when the error is version-specific, the same runtime version
   as the failing job (PHP, Node, database). Compare CI's versions with what the lock files need
   (`composer.lock` platform, `package-lock.json` engines): "works locally, fails in CI" is mostly a version gap,
   a missing service (database, Redis), a missing env var or secret, or a cache.
3. Fix the cause in the code, the lock file or the project's declared requirements. Change the workflow only when
   it is what is wrong (wrong version, missing service or step), and keep its intent: never skip, loosen or delete
   tests or steps to make it green.
4. If a runtime version is dropped from a matrix, also update the project's stated requirement (for example
   `"php"` in composer.json, `engines` in package.json) so they agree.
5. Say in the summary what failed, why, and how the fix was checked. A change under `.github/workflows/` needs a
   GitHub token with the workflow permission to push.
