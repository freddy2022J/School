<?php declare(strict_types=1); /* Included inside a <style> block by preview.php and print.php so the two never drift out of sync. */ ?>
body { background: #e2e8f0; }
.report-card { box-shadow: 0 1px 3px rgba(0,0,0,0.2); background: #fff; }
.watermark {
    position: absolute;
    top: 45%;
    left: 50%;
    transform: translate(-50%, -50%) rotate(-30deg);
    font-size: 4rem;
    font-weight: 700;
    color: rgba(148, 163, 184, 0.18);
    white-space: nowrap;
    pointer-events: none;
    z-index: 0;
}
@media print {
    body { background: #fff; }
    .no-print { display: none !important; }
    .report-card { box-shadow: none; page-break-after: always; }
    .report-card:last-child { page-break-after: auto; }
}
