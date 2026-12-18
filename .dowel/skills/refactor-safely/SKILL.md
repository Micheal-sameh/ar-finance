---
name: refactor-safely
description: Split large files and untangle structure without changing behaviour.
steps:
  - fix
topics:
  - architecture
  - refactor
  - oversized
  - large file
  - split
  - god file
  - duplication
---

# Refactoring without changing behaviour

1. Read the file and its callers; note the public surface (exports, routes, props) that must stay the same.
2. Extract by responsibility in small steps (move a function, a hook, a sub-component, a service method), keeping
   names and signatures; update imports.
3. No behaviour changes mixed in: no renames of public APIs, no logic fixes, no formatting sweeps of untouched code.
4. Run the type check and the tests that cover the file after each step.
5. Summarise what moved where, so the reviewer can read the diff as moves.
