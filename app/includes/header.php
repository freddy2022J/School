<?php
declare(strict_types=1);
// Expects: $pageTitle (string) set by the including page before this include.
// $conn (mysqli) is set by config.php, required before this include on every page.
$pageTitle = $pageTitle ?? APP_NAME;

// Single-school deployment: the school's own name/logo is the brand shown in
// the title bar, header and sidebar, not the generic software product name.
$school = get_primary_school($conn);
$schoolName = (!empty($school['short_name']) ? $school['short_name'] : ($school['name'] ?? null)) ?: APP_NAME;
$schoolLogoPath = $school['logo_path'] ?? null;

// Accent color: a fixed, whitelisted palette (never a freeform hex), since
// Tailwind is loaded via CDN below and can't compile arbitrary DB-driven
// utility classes at runtime. Each entry mirrors that color's actual
// Tailwind-50/700 hex pair, so the 'blue' default renders pixel-identical
// to the hardcoded bg-blue-50/text-blue-700 classes this replaces.
$accentPalette = [
    'blue' => ['bg' => '#eff6ff', 'text' => '#1d4ed8'],
    'green' => ['bg' => '#f0fdf4', 'text' => '#15803d'],
    'amber' => ['bg' => '#fffbeb', 'text' => '#b45309'],
    'red' => ['bg' => '#fef2f2', 'text' => '#b91c1c'],
    'violet' => ['bg' => '#f5f3ff', 'text' => '#6d28d9'],
    'slate' => ['bg' => '#f8fafc', 'text' => '#334155'],
];
$accent = $accentPalette[$school['accent_color'] ?? 'blue'] ?? $accentPalette['blue'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> | <?= h($schoolName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --brand-accent-bg: <?= h($accent['bg']) ?>; --brand-accent-text: <?= h($accent['text']) ?>; }
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
        /* Desktop app-shell: the sidebar stays pinned; only <main> scrolls.
           Bounding main's own height keeps the sticky sidebar's containing block
           no taller than the viewport, so it can never "run out of room" and
           detach near the bottom of a long page. */
        @media (min-width: 768px) {
            main.flex-1 { height: 100vh; overflow-y: auto; }
        }

        /* Base form-control sizing, site-wide. Tailwind's Play CDN has no
           forms plugin, so a bare `border-slate-300` input (the pattern used
           across every module) gets no padding/height at all and renders as
           a tiny, cramped native control -- confirmed visually before
           landing on this rule. Tested wrapping this in `@layer base` /
           `@layer components` first (Tailwind's utilities live in their own
           layer, and layered CSS normally cedes to unlayered CSS regardless
           of specificity), but Tailwind's CDN build resets padding/border-
           width for input/select/textarea as part of its own Preflight, and
           that reset kept winning inside either named layer. Left unlayered:
           every module's inputs get properly sized (verified with a live
           screenshot), and a grep across every module confirmed zero
           existing inputs rely on a bigger custom size that this would
           clobber -- if a future page ever needs a genuinely oversized
           input, its utility classes can win with a plain !important. */
        input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="file"]),
        select,
        textarea {
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            border-width: 1px;
            border-color: #cbd5e1;
            border-radius: 0.5rem;
            background-color: #fff;
            color: #1e293b;
        }
        input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="file"]):focus,
        select:focus,
        textarea:focus {
            outline: 2px solid transparent;
            outline-offset: 2px;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.25);
        }
        input:disabled, select:disabled, textarea:disabled {
            background-color: #f1f5f9;
            color: #94a3b8;
            cursor: not-allowed;
        }
        /* `appearance: none` is load-bearing, not decorative: without it,
           Chrome's native <select> widget silently ignores the padding
           above (confirmed via computed-style inspection -- border-width/
           radius/color all applied, padding alone stayed 0), so selects
           rendered visibly smaller than same-styled text inputs. Redrawing
           the dropdown arrow by hand is the tradeoff for CSS actually
           controlling the box. */
        select {
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.6rem center;
            background-size: 1rem;
            padding-right: 2rem;
        }
        input[type="checkbox"], input[type="radio"] {
            width: 1rem;
            height: 1rem;
            accent-color: #1e40af;
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen">
