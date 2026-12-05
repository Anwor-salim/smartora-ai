---
name: unslop
description: Transforms generic AI-generated UI ("AI slop") into intentional, cohesive, human-crafted interfaces through a strict Audit, 5-line Design Direction (with user approval), and 9 ordered passes (Spacing, Color, Icons, Copy, Type, Layout, Details, Visuals, Motion).
---

# Unslop — Intentional UI Design Refinement

Based on the Unslop methodology by Damir Sokolovsky (CC BY 4.0), adapted for SmartOra (Nuxt 4, Tailwind CSS v4, RTL Arabic, Cairo typography).

## Strict Workflow Rules

### 1. Stage 1 — The Audit (Before Touching Code)
Inspect every target file/screen first and produce a concrete audit listing every sign of generic AI-generated UI (*slop*) with file paths and line references:
- **Color sprawl:** Multiple pastel icon backgrounds ("rainbow KPI soup"), arbitrary gradients, or competing accent colors.
- **Typography monotony:** Overuse of `font-black` (`900`) on labels/badges/table cells, missing `tabular-nums` on numbers/times, or Latin typographic rules (`uppercase tracking-wider`) applied to Arabic text.
- **Competing primary CTAs:** Multiple solid dark/brand buttons fighting for attention in one header.
- **Decorative clutter:** Eyebrow indicator dots above headings, emoji spam in UI labels, redundant subtitles that restate the next card, and raw text symbols (`✕`) instead of Lucide icons.
- **Motion slop:** Bouncy `scale-105` hover transforms on static cards or icons.
- **Weak boundaries:** Invisible `border-gray-100` on off-white canvases and inconsistent border radii.

### 2. Stage 2 — The 5-Line Custom Design Direction (Wait for Approval)
Propose a concise **5-line design direction** specific to the product's operational context (never use vague filler words like "modern", "sleek", or "clean"). Wait for explicit user approval before editing code.

### 3. Stage 3 — The 9 Ordered Passes
Execute edits in this exact sequence so earlier structural decisions govern finer details:
1. **Spacing:** Establish consistent padding, gap rhythm, and breathing room (avoid cramped multi-line fixed-height headers like `h-16` with 3 stacked lines).
2. **Color:** Strictly limit `#10B981` (Emerald) to primary actions and active states. Use neutral `slate-50/100` containers for non-semantic icons; keep color semantic (`approved`, `pending`, `recurring`, `blocked`). Never use banned colors (`#F5B700`, `#E2A800`).
3. **Icons:** Uniform stroke icons (`lucide-vue-next`), matching optical sizes (`h-4 w-4` in buttons, `h-4.5 w-4.5` in nav/cards), proper `<X />` icons for modal close buttons.
4. **Copy:** Concise, direct Arabic operational labels. Remove redundant helper filler.
5. **Type:** Clear hierarchy (`font-extrabold` 800 for page titles and primary KPI values with `tabular-nums`; `font-semibold`/`font-bold` 600–700 for labels and buttons; normal tracking on Arabic).
6. **Layout:** Consistent `rounded-2xl` surface geometry, clear `border-slate-200/80` separation over `#F6F7F9`, single primary CTA + quiet secondary actions per header.
7. **Details:** Uniform table/grid cell min-heights, crisp focus states, aligned badges.
8. **Visuals:** Clean charts/tables without decorative eyebrow dots.
9. **Motion:** Restrained color/border transitions (`transition-colors duration-150`); zero bouncy scaling on cards/icons.
