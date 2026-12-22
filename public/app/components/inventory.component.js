/** Inventory: stock levels per branch, restocking, stock takes and movement history. */
(function () {
    'use strict';

    angular.module('retailHub').component('inventoryPage', {
        templateUrl: 'app/components/inventory.html',
        controller: ['$timeout', 'Api', 'Session', 'Toast', function ($timeout, Api, Session, Toast) {
            var vm = this;
            var timer = null;

            vm.session = Session;
            vm.filters = { search: '', low_only: false, page: 1 };
            vm.rows = [];
            vm.meta = null;
            vm.loading = true;
            vm.dialog = null;   // { mode: 'restock' | 'adjust' | 'history', stock, form, movements }

            vm.$onInit = load;

            vm.onSearch = function () {
                $timeout.cancel(timer);
                timer = $timeout(function () { vm.filters.page = 1; load(); }, 300);
            };

            vm.reload = function () { vm.filters.page = 1; load(); };
            vm.goTo = function (page) { vm.filters.page = page; load(); };

            /** Mirrors the API's StockPolicy so buttons only show when they will work. */
            vm.canManage = function (stock) {
                var user = Session.user();
                return user.role === 'admin' || (user.role === 'manager' && stock.branch.id === user.branch_id);
            };

            vm.open = function (mode, stock) {
                vm.dialog = { mode: mode, stock: stock, busy: false, error: null };

                if (mode === 'restock') {
                    vm.dialog.form = { quantity: null, note: '' };
                } else if (mode === 'adjust') {
                    vm.dialog.form = { quantity: stock.quantity, reorder_level: stock.reorder_level, reason: '' };
                } else {
                    vm.dialog.movements = null;
                    Api.movements(stock.id).then(function (res) { vm.dialog.movements = res.data; });
                }
            };

            vm.close = function () { vm.dialog = null; };

            vm.save = function () {
                var d = vm.dialog;
                d.busy = true;
                d.error = null;

                var call = d.mode === 'restock' ? Api.restock(d.stock.id, d.form) : Api.adjustStock(d.stock.id, d.form);

                call.then(function (res) {
                    angular.extend(d.stock, res.data);
                    Toast.success(d.mode === 'restock'
                        ? 'Added ' + d.form.quantity + ' × ' + d.stock.product.name + '.'
                        : 'Stock take saved for ' + d.stock.product.name + '.');
                    vm.close();
                }).catch(function (err) {
                    d.error = Api.errorMessage(err);
                }).finally(function () { d.busy = false; });
            };

            vm.difference = function () {
                var d = vm.dialog;
                return d && d.form && d.form.quantity !== null ? d.form.quantity - d.stock.quantity : 0;
            };

            function load() {
                vm.loading = true;
                Api.inventory({
                    search: vm.filters.search || undefined,
                    low_only: vm.filters.low_only ? 1 : undefined,
                    page: vm.filters.page
                })
                    .then(function (res) {
                        vm.rows = res.data;
                        vm.meta = res.meta;
                    })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            }
        }]
    });
})();
