---
name: frontend-react
description: "React / TypeScript frontend changes: components, hooks, types and accessibility."
steps:
  - fix
topics:
  - frontend
  - react
  - component
  - components
  - hook
  - hooks
  - jsx
  - tsx
  - accessibility
  - a11y
paths:
  - resources/js/**
  - src/**/*.tsx
  - src/**/*.jsx
  - app/**/*.tsx
  - components/**
---

# Frontend changes (React + TypeScript)

- Match the existing component style, folder layout and UI kit; reuse components and hooks before adding new ones.
- Split a large component by responsibility: data and effects into a custom hook (`useX`), repeated markup into a
  child component, constants out of the render file. Keep props typed; no `any` (use `unknown` + a type guard).
- Data comes from props (Inertia) or one API module; do not call fetch/axios from deep inside components.
- Accessibility: buttons are `<button>`, images have `alt`, inputs have labels, clickable things are reachable by
  keyboard.
- Remove `console.log` you add. Run the type check and linter on the files you changed.
