/** Product catalogue (admins only): add products and change prices. */
(function () {
    'use strict';

    angular.module('retailHub').component('productsPage', {
        templateUrl: 'app/components/products.html',
        controller: ['$timeout', 'Api', 'Toast', function ($timeout, Api, Toast) {
            var vm = this;
            var timer = null;

            vm.filters = { search: '', category_id: null, page: 1 };
            vm.rows = [];
            vm.categories = [];
            vm.loading = true;
            vm.editing = null;

            vm.$onInit = function () {
                Api.categories().then(function (res) { vm.categories = res.data; });
                load();
            };

            vm.onSearch = function () {
                $timeout.cancel(timer);
                timer = $timeout(function () { vm.filters.page = 1; load(); }, 300);
            };
            vm.reload = function () { vm.filters.page = 1; load(); };
            vm.goTo = function (page) { vm.filters.page = page; load(); };

            vm.margin = function (p) {
                return p.price > 0 && p.cost !== undefined ? Math.round((p.price - p.cost) / p.price * 100) : null;
            };

            vm.create = function () {
                vm.editing = { form: { sku: '', barcode: '', name: '', category_id: null, price: null, cost: null, is_active: true } };
            };

            vm.edit = function (product) {
                vm.editing = {
                    product: product,
                    form: {
                        sku: product.sku, barcode: product.barcode, name: product.name, category_id: product.category_id,
                        price: product.price, cost: product.cost, is_active: product.is_active
                    }
                };
            };

            vm.close = function () { vm.editing = null; };

            vm.save = function () {
                var e = vm.editing;
                var body = angular.copy(e.form);
                if (!body.barcode) { body.barcode = null; }
                e.busy = true;
                e.error = null;

                var call = e.product ? Api.updateProduct(e.product.id, body) : Api.createProduct(body);
                call.then(function (res) {
                    Toast.success((e.product ? 'Saved ' : 'Added ') + res.data.name + '.');
                    vm.close();
                    load();
                }).catch(function (err) {
                    e.error = Api.errorMessage(err);
                }).finally(function () { e.busy = false; });
            };

            function load() {
                vm.loading = true;
                Api.products({
                    search: vm.filters.search || undefined,
                    category_id: vm.filters.category_id || undefined,
                    include_inactive: 1,
                    page: vm.filters.page,
                    per_page: 25,
                    branch_id: null   // catalogue view: no branch stock needed
                })
                    .then(function (res) { vm.rows = res.data; vm.meta = res.meta; })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            }
        }]
    });
})();
