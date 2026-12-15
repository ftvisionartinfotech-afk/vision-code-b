<?php

/**
 * Shared Head Inclusion.
 * Provides Google Fonts, Tailwind CSS with the Stitch Social Mission Control theme configuration,
 * and Material Symbols Outlined stylesheet.
 */
?>
<script>
// Force session expiration if browser window/tab was closed and reopened
const path = window.location.pathname;
const isPublicAuthPage = path.indexOf('/auth/login.php') !== -1 || 
                         path.indexOf('/auth/forgot_password.php') !== -1 || 
                         path.indexOf('/auth/reset_password.php') !== -1 || 
                         path.indexOf('/auth/logout.php') !== -1;
if (!isPublicAuthPage) {
    if (!sessionStorage.getItem('session_active')) {
        window.location.href = '<?php echo rtrim(DASHBOARD_BASE_URL, "/"); ?>/auth/logout.php';
    }
}
</script>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>

<!-- Fonts -->
<link href="https://fonts.googleapis.com" rel="preconnect"/>
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
<link href="https://fonts.googleapis.com/css2?family=poppins:wght@400;500;600&family=Space+Grotesk:wght@600;700&family=IBM+Plex+Mono:wght@500;600&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=poppins:wght@100..900&family=Space+Grotesk:wght@100..900&display=swap" rel="stylesheet"/>
<link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
<!-- Tailwind -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>

<!-- Theme Config -->
<script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            "colors": {
                    "surface-bright": "#f8f9fc",
                    "surface-container-lowest": "#ffffff",
                    "tertiary-fixed-dim": "#bdc6dd",
                    "tertiary": "#394254",
                    "on-background": "#191c1e",
                    "surface-variant": "#e1e2e5",
                    "inverse-surface": "#2e3133",
                    "surface-dim": "#d9dadd",
                    "secondary-fixed": "#dbe2fb",
                    "primary-fixed": "#b2ebf2",
                    "surface": "#f8f9fc",
                    "primary-fixed-dim": "#80deea",
                    "surface-container-highest": "#e1e2e5",
                    "primary": "#1ea4a0",
                    "secondary-container": "#24b4af36",
                    "on-tertiary-fixed": "#121c2c",
                    "secondary-fixed-dim": "#bfc6de",
                    "on-tertiary-container": "#c7d0e7",
                    "on-secondary-fixed-variant": "#3f465a",
                    "on-surface-variant": "#454653",
                    "error-container": "#ffdad6",
                    "surface-container": "#edeef1",
                    "on-error-container": "#93000a",
                    "surface-container-low": "#f2f3f6",
                    "outline": "#757685",
                    "background": "#f8f9fc",
                    "secondary": "#575e73",
                    "on-primary-fixed": "#004d40",
                    "primary-container": "#00adb5",
                    "surface-tint": "#00acc1",
                    "on-secondary-container": "#5b6277",
                    "on-primary": "#ffffff",
                    "on-tertiary": "#ffffff",
                    "inverse-primary": "#80deea",
                    "tertiary-container": "#50596d",
                    "outline-variant": "#c6c5d6",
                    "on-primary-fixed-variant": "#00796b",
                    "on-error": "#ffffff",
                    "on-primary-container": "#e0f7fa",
                    "surface-container-high": "#e7e8eb",
                    "on-surface": "#191c1e",
                    "on-secondary-fixed": "#141b2d",
                    "on-secondary": "#ffffff",
                    "tertiary-fixed": "#d9e2fa",
                    "inverse-on-surface": "#f0f1f4",
                    "on-tertiary-fixed-variant": "#3e475a",
                    "error": "#ba1a1a"
            },
            "borderRadius": {
                    "DEFAULT": "0.25rem",
                    "lg": "0.5rem",
                    "xl": "0.75rem",
                    "full": "9999px"
            },
            "spacing": {
                    "base": "4px",
                    "sm": "8px",
                    "md": "16px",
                    "gutter": "16px",
                    "xl": "32px",
                    "xs": "4px",
                    "container-padding": "24px",
                    "lg": "24px"
            },
            "fontFamily": {
                    "body-sm": ["poppins"],
                    "display-lg": ["poppins"],
                    "display-md": ["poppins"],
                    "body-lg": ["poppins"],
                    "body-md": ["poppins"],
                    "data-label": ["poppins"],
                    "headline-sm": ["poppins"],
                    "data-metric": ["poppins"],
                    "display-lg-mobile": ["poppins"]
            },
            "fontSize": {
                    "body-sm": ["17px", {"lineHeight": "18px", "fontWeight": "500"}],
                    "display-lg": ["36px", {"lineHeight": "44px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                    "display-md": ["28px", {"lineHeight": "36px", "letterSpacing": "-0.01em", "fontWeight": "600"}],
                    "body-lg": ["16px", {"lineHeight": "24px", "fontWeight": "500"}],
                    "body-md": ["17px", {"lineHeight": "20px", "fontWeight": "500"}],
                    "data-label": ["12px", {"lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "500"}],
                    "headline-sm": ["20px", {"lineHeight": "28px", "fontWeight": "600"}],
                    "data-metric": ["14px", {"lineHeight": "20px", "fontWeight": "600"}],
                    "display-lg-mobile": ["28px", {"lineHeight": "34px", "fontWeight": "700"}]
            }
          },
        },
      }
</script>

<style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            display: inline-block;
            line-height: 1;
            text-transform: none;
            letter-spacing: normal;
            word-wrap: normal;
            white-space: nowrap;
            direction: ltr;
        }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        /* ── Mobile Layout ─────────────────────────────── */
        @media (max-width: 1023px) {
            main {
                margin-left: 0 !important;
                padding-left: 0.75rem !important;
                padding-right: 0.75rem !important;
                padding-top: 4.5rem !important;
            }
            header {
                left: 0 !important;
                padding-left: 0.75rem !important;
                padding-right: 0.75rem !important;
            }
        }

        /* ── Mobile Tables: horizontal scroll ────────── */
        @media (max-width: 767px) {
            .overflow-x-auto, table {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            table {
                font-size: 11px !important;
                min-width: 100%;
            }
            table th, table td {
                padding: 6px 8px !important;
                white-space: nowrap;
            }
            .font-display-lg, h1.font-display-lg {
                font-size: 22px !important;
                line-height: 28px !important;
            }
            .font-headline-sm, h2, h3 {
                font-size: 15px !important;
            }
            button, a.btn, .btn {
                font-size: 12px !important;
            }
            .p-lg {
                padding: 12px !important;
            }
            .px-lg {
                padding-left: 12px !important;
                padding-right: 12px !important;
            }
            .py-lg {
                padding-top: 12px !important;
                padding-bottom: 12px !important;
            }
            .grid.grid-cols-4 {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
            .flex-wrap { flex-wrap: wrap !important; }
            .btn-platform-filter {
                font-size: 11px !important;
                padding: 2px 8px !important;
            }
            .mobile-hidden {
                display: none !important;
            }
            #analytics-ledger-content table th:nth-child(1),
            #analytics-ledger-content table td:nth-child(1) {
                width: 36px;
            }
            #sync-label, #refresh-label {
                display: none !important;
            }
        }

        /* ── Very small screens (< 480px) ───────────── */
        @media (max-width: 479px) {
            .grid.grid-cols-4,
            .grid.grid-cols-3 {
                grid-template-columns: repeat(1, minmax(0, 1fr)) !important;
            }
            .grid.grid-cols-2 {
                grid-template-columns: repeat(1, minmax(0, 1fr)) !important;
            }
            .grid.md\:grid-cols-2 {
                grid-template-columns: repeat(1, minmax(0, 1fr)) !important;
            }
            table {
                font-size: 10px !important;
            }
        }
    </style>
