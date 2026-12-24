{{-- Back-office home of both roles: "today at the harbour". The dashboard component renders the page header too. --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
    @endphp

    @include('admin.components.flash')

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
                    datasets: [{ label: 'Paid revenue', data: [], borderRadius: 6, borderSkipped: false, maxBarThickness: 40, categoryPercentage: 0.7 }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 300 },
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
                        x: { grid: { display: false }, border: { display: false }, ticks: { font: { family: 'Inter', size: 12 } } },
                        y: { beginAtZero: true, grid: { drawTicks: false }, border: { display: false, dash: [3, 4] }, ticks: { maxTicksLimit: 5, padding: 10, font: { family: 'Inter', size: 12 }, callback: short } },
                    },
                },
            });

            if (sales) {
                chart.data.datasets[0].data = sales;
            }

            // The month in progress is the solid bar; finished months sit back
            const series = chart.data.labels.map((label, month) => themeColor('--p', month === thisMonth ? 1 : 0.4));
            const text = themeColor('--bc', 0.6);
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

    <livewire:dashboard :scope="$scope" />

@include('admin.partials.footer')
