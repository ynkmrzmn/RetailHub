/** Audit log viewer (managers see their branch, admins see everything). */
(function () {
    'use strict';

    angular.module('retailHub').component('auditPage', {
        templateUrl: 'app/components/audit.html',
        controller: ['Api', 'Toast', function (Api, Toast) {
            var vm = this;

            vm.filters = { action: '', page: 1 };
            vm.rows = [];
            vm.loading = true;
            vm.expanded = {};

            vm.groups = [
                { value: '', label: 'All activity' },
                { value: 'auth', label: 'Sign-ins and failures' },
                { value: 'sale', label: 'Sales and voids' },
                { value: 'stock', label: 'Stock changes' },
                { value: 'product', label: 'Product and price changes' },
                { value: 'member', label: 'Member registrations' }
            ];

            vm.$onInit = load;
            vm.reload = function () { vm.filters.page = 1; load(); };
            vm.goTo = function (page) { vm.filters.page = page; load(); };
            vm.toggle = function (id) { vm.expanded[id] = !vm.expanded[id]; };

            /** "auth.failed" -> "danger" so failed sign-ins and voids stand out. */
            vm.tone = function (action) {
                if (action === 'auth.failed' || action === 'auth.blocked' || action === 'sale.voided') { return 'danger'; }
                if (action.indexOf('product.') === 0 || action === 'stock.adjusted') { return 'warn'; }
                return 'muted';
            };

            /** One-line summary of what changed, e.g. "price_sen: 1000 → 1250". */
            vm.changes = function (log) {
                var oldV = log.old_values || {};
                var newV = log.new_values || {};
                return Object.keys(angular.extend({}, oldV, newV)).filter(function (key) {
                    return !(key in oldV && key in newV && oldV[key] === newV[key]);   // skip unchanged values
                }).map(function (key) {
                    if (key in oldV && key in newV) { return key + ': ' + oldV[key] + ' → ' + newV[key]; }
                    return key + ': ' + (key in newV ? newV[key] : oldV[key]);
                }).join(' · ');
            };

            function load() {
                vm.loading = true;
                Api.auditLogs({ action: vm.filters.action || undefined, page: vm.filters.page })
                    .then(function (res) { vm.rows = res.data; vm.meta = res.meta; })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            }
        }]
    });
})();
