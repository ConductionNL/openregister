# The dashboard's chart draws without animation

## Why
The OpenRegister Dashboard is the one OR budget page over the ADR-124 line
(total - floor ~290 ms). Its objects-distribution pie ran ApexCharts' default
800 ms animation, which redraws the SVG and measures every text on each frame:
main-thread work on every load. The register detail charts already turned
animations off for the same reason (detailChartOptions.js).

## What changes
`pieChartOptions()` sets `chart.animations.enabled = false`.

## Impact
src/views/dashboard/dashboardWidgets.js; the DashboardIndex markup golden carries the option.
