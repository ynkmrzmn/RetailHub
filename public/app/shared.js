/**
 * Shared filters, directives and small components used across pages.
 */
(function () {
    'use strict';

    var app = angular.module('retailHub');

    /* ---------- Filters ---------- */

    // 1234.5 -> "RM 1,234.50"
    app.filter('rm', function () {
        return function (value) {
            var n = Number(value || 0);
            return 'RM ' + n.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
    });

    app.filter('titlecase', function () {
        return function (text) {
            return String(text || '').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        };
    });

    app.filter('paymentLabel', function () {
        var labels = { cash: 'Cash', card: 'Card', ewallet: 'E-wallet' };
        return function (method) { return labels[method] || method; };
    });

    /* ---------- Icons (inline SVG, stroke style) ---------- */

    var ICONS = {
        grid: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
        cart: 'M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h8.1a2 2 0 0 0 2-1.5L21 8H6.2M9.5 21h.01M17.5 21h.01',
        receipt: 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6M9 16h3',
        box: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
        tag: 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8zM7 7h.01',
        shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10zM9 12l2 2 4-4',
        logout: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
        plus: 'M12 5v14M5 12h14',
        minus: 'M5 12h14',
        x: 'M18 6 6 18M6 6l12 12',
        alert: 'M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01',
        check: 'M20 6 9 17l-5-5',
        printer: 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
        user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
        history: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 3',
        edit: 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
        scan: 'M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 8v8M11 8v8M15 8v8M18 8v8'
    };

    app.directive('rhIcon', function () {
        return {
            restrict: 'E',
            link: function (scope, element, attrs) {
                var path = ICONS[attrs.name] || ICONS.box;
                element.html('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' + path + '"/></svg>');
            }
        };
    });

    /* ---------- Behaviour directives ---------- */

    // Puts the cursor in a field as soon as it appears (search boxes, modals).
    app.directive('rhAutofocus', ['$timeout', function ($timeout) {
        return {
            restrict: 'A',
            link: function (scope, element) {
                $timeout(function () { element[0].focus(); }, 50);
            }
        };
    }]);

    // Runs an expression when Escape is pressed, e.g. to close a modal.
    app.directive('rhOnEscape', ['$document', function ($document) {
        return {
            restrict: 'A',
            link: function (scope, element, attrs) {
                function onKey(e) {
                    if (e.key === 'Escape') { scope.$apply(attrs.rhOnEscape); }
                }
                $document.on('keydown', onKey);
                scope.$on('$destroy', function () { $document.off('keydown', onKey); });
            }
        };
    }]);

    /* ---------- Chart.js wrapper ---------- */

    // <canvas rh-chart="vm.chartConfig"></canvas> redraws whenever the config object changes.
    app.directive('rhChart', function () {
        return {
            restrict: 'A',
            scope: { config: '<rhChart' },
            link: function (scope, element) {
                var chart = null;

                scope.$watch('config', function (config) {
                    if (chart) { chart.destroy(); chart = null; }
                    if (config && window.Chart) { chart = new window.Chart(element[0], config); }
                });

                scope.$on('$destroy', function () { if (chart) { chart.destroy(); } });
            }
        };
    });

    /* ---------- Pager (works with Laravel's paginated resource "meta") ---------- */

    app.component('rhPager', {
        bindings: { meta: '<', onPage: '&' },
        template:
            '<div class="pager" ng-if="$ctrl.meta && $ctrl.meta.total > 0">' +
            '  <span class="muted">Showing {{$ctrl.meta.from}}-{{$ctrl.meta.to}} of {{$ctrl.meta.total}}</span>' +
            '  <div class="pager-buttons" ng-if="$ctrl.meta.last_page > 1">' +
            '    <button class="btn btn-ghost btn-sm" ng-disabled="$ctrl.meta.current_page <= 1"' +
            '      ng-click="$ctrl.onPage({page: $ctrl.meta.current_page - 1})">Previous</button>' +
            '    <span class="pager-page">Page {{$ctrl.meta.current_page}} of {{$ctrl.meta.last_page}}</span>' +
            '    <button class="btn btn-ghost btn-sm" ng-disabled="$ctrl.meta.current_page >= $ctrl.meta.last_page"' +
            '      ng-click="$ctrl.onPage({page: $ctrl.meta.current_page + 1})">Next</button>' +
            '  </div>' +
            '</div>'
    });

    /* ---------- Empty / loading state ---------- */

    app.component('rhEmpty', {
        bindings: { loading: '<', text: '@' },
        template:
            '<div class="empty">' +
            '  <span ng-if="$ctrl.loading" class="spinner" aria-hidden="true"></span>' +
            '  <span>{{ $ctrl.loading ? "Loading…" : $ctrl.text }}</span>' +
            '</div>'
    });
})();
