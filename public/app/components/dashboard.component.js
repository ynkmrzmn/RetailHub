/** Dashboard: today's numbers, a 7-day revenue chart, best sellers and low-stock alerts. */
(function () {
    'use strict';

    // Chart colours come from a colour-blind-safe categorical palette (see css/app.css).
    var SERIES_1 = '#257de0';
    var GRID = 'rgba(17, 24, 39, 0.07)';
    var TEXT_MUTED = '#6b7280';

    angular.module('retailHub').component('dashboardPage', {
        templateUrl: 'app/components/dashboard.html',
        controller: ['$filter', 'Api', 'Session', 'Toast', function ($filter, Api, Session, Toast) {
            var vm = this;
            var rm = $filter('rm');

            vm.loading = true;
            vm.session = Session;
            vm.showTable = false;

            vm.$onInit = function () {
                Api.dashboard()
                    .then(function (data) {
                        vm.data = data;
                        vm.chart = buildChart(data.trend);
                        vm.mix = buildPaymentMix(data.payment_mix);
                        vm.weekTotal = data.trend.reduce(function (sum, d) { return sum + d.revenue; }, 0);
                    })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            };

            function buildChart(trend) {
                return {
                    type: 'bar',
                    data: {
                        labels: trend.map(function (d) { return d.label; }),
                        datasets: [{
                            label: 'Revenue',
                            data: trend.map(function (d) { return d.revenue; }),
                            backgroundColor: SERIES_1,
                            hoverBackgroundColor: '#1a66bd',
                            maxBarThickness: 24,
                            borderRadius: { topLeft: 4, topRight: 4 },
                            borderSkipped: 'bottom'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 300 },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                displayColors: false,
                                callbacks: {
                                    title: function (items) { return trend[items[0].dataIndex].label; },
                                    label: function (item) {
                                        var day = trend[item.dataIndex];
                                        return [rm(day.revenue), day.transactions + ' transactions'];
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: TEXT_MUTED }, border: { color: GRID } },
                            y: {
                                beginAtZero: true,
                                grid: { color: GRID },
                                border: { display: false },
                                ticks: {
                                    color: TEXT_MUTED,
                                    maxTicksLimit: 5,
                                    callback: function (v) { return 'RM ' + Number(v).toLocaleString('en-MY'); }
                                }
                            }
                        }
                    }
                };
            }

            /** Share of the last 30 days' revenue by payment method, for the segmented bar. */
            function buildPaymentMix(rows) {
                var order = ['card', 'ewallet', 'cash'];
                var total = rows.reduce(function (sum, r) { return sum + r.revenue; }, 0);

                return order.map(function (method, i) {
                    var row = rows.filter(function (r) { return r.method === method; })[0] || { revenue: 0, transactions: 0 };
                    return {
                        method: method,
                        slot: i + 1,
                        revenue: row.revenue,
                        transactions: row.transactions,
                        share: total ? Math.round(row.revenue / total * 1000) / 10 : 0
                    };
                }).filter(function (m) { return m.revenue > 0; });
            }
        }]
    });
})();
