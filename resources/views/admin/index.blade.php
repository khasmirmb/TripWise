{{-- Back-office home of every role. The dashboard component renders the page heading and picks the sections. --}}
@include('admin.partials.header')

    {{-- The sign-in "Welcome back!" is not an alert: the page heading greets the person --}}
    @php session()->forget('message'); @endphp
    @include('admin.components.flash')

    @can('payments')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script>
        // A daisyUI theme colour (--p primary, --bc text, --b3 border) as rgba(), which Chart.js can parse.
        // The variables hold oklch components, so one pixel is painted and read back.
        function themeColor(name, alpha = 1) {
            const ctx = themeColor.ctx ??= document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            ctx.clearRect(0, 0, 1, 1);
            ctx.fillStyle = `oklch(${getComputedStyle(document.documentElement).getPropertyValue(name)})`;
            ctx.fillRect(0, 0, 1, 1);
            const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
            return `rgba(${r}, ${g}, ${b}, ${alpha})`;
        }

        // Called by the dashboard component: the first call draws the chart, later calls (every poll) refresh it.
        // Without `sales` it only repaints, which is what the theme toggle needs.
        function revenueChart(canvas, sales) {
            const peso = (value, digits) => '₱ ' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: digits, maximumFractionDigits: digits });
            // Axis labels stay short: ₱ 12k, ₱ 1.5M
            const short = (value) => '₱ ' + Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(value);
            const thisMonth = Number(new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'numeric' }).format(new Date())) - 1;

            const chart = Chart.getChart(canvas) ?? new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                    datasets: [{ label: 'Paid revenue', data: sales, borderRadius: 4, maxBarThickness: 40, categoryPercentage: 0.7 }],
                },
                // The figures worth reading are printed: this month and the best month. The rest are in the tooltip and the table.
                plugins: [{
                    id: 'values',
                    afterDatasetsDraw(chart) {
                        const { ctx, chartArea } = chart, data = chart.data.datasets[0].data;
                        ctx.save();
                        ctx.font = '700 13px "Bricolage Grotesque", Inter, sans-serif';
                        ctx.fillStyle = themeColor('--bc');
                        ctx.textAlign = 'center';
                        const best = data.indexOf(Math.max(...data)), bars = chart.getDatasetMeta(0).data;
                        // Two figures closer than this would print over each other
                        const apart = Math.abs(bars[best].x - bars[thisMonth].x) > 90;
                        (apart ? [best, thisMonth] : [thisMonth]).forEach((month) => {
                            const bar = bars[month];
                            if (! bar || ! data[month]) return;
                            const text = peso(data[month], 0), half = ctx.measureText(text).width / 2;
                            ctx.fillText(text, Math.min(chartArea.right - half, Math.max(chartArea.left + half, bar.x)), bar.y - 8);
                        });
                        ctx.restore();
                    },
                }],
                options: {
                    layout: { padding: { top: 24 } },
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false, // bars would slide in from January, on a slow PC long enough to misread
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            displayColors: false, padding: 10, cornerRadius: 10,
                            titleFont: { family: 'Inter', weight: '500', size: 12 },
                            bodyFont: { family: '"Bricolage Grotesque", Inter', weight: '700', size: 15 },
                            callbacks: { label: (item) => peso(item.parsed.y, 2) },
                        },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, font: { family: 'Inter', size: 12 } } },
                        y: { beginAtZero: true, grid: { drawTicks: false }, border: { display: false, dash: [3, 4] }, ticks: { maxTicksLimit: 5, padding: 10, font: { family: 'Inter', size: 12 }, callback: short } },
                    },
                },
            });

            if (sales) {
                chart.data.datasets[0].data = sales;
            }

            // The month in progress is the solid bar; finished months sit back
            const series = chart.data.labels.map((label, month) => themeColor('--p', month === thisMonth ? 1 : 0.55));
            const text = themeColor('--bc', 0.75);
            chart.data.datasets[0].backgroundColor = series;
            chart.data.datasets[0].hoverBackgroundColor = themeColor('--p');
            chart.options.plugins.tooltip.backgroundColor = themeColor('--n');
            chart.options.plugins.tooltip.titleColor = themeColor('--nc', 0.7);
            chart.options.plugins.tooltip.bodyColor = themeColor('--nc');
            chart.options.scales.x.ticks.color = text;
            chart.options.scales.y.ticks.color = text;
            chart.options.scales.y.grid.color = themeColor('--b3');
            chart.update();

            revenueChart.canvas = canvas;
        }

        // Repaint with the new theme's colours when the light/dark toggle flips data-theme
        new MutationObserver(() => revenueChart.canvas && revenueChart(revenueChart.canvas))
            .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    </script>
    @endcan

    <livewire:dashboard />

@include('admin.partials.footer')
