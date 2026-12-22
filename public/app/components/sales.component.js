/** Sales history, receipt details and (for managers) voiding a sale. */
(function () {
    'use strict';

    angular.module('retailHub').component('salesPage', {
        templateUrl: 'app/components/sales.html',
        controller: ['$filter', 'Api', 'Session', 'Toast', function ($filter, Api, Session, Toast) {
            var vm = this;
            var toDate = function (d) { return d ? $filter('date')(d, 'yyyy-MM-dd') : undefined; };

            vm.session = Session;
            vm.filters = { search: '', status: '', from: null, to: null, page: 1 };
            vm.rows = [];
            vm.loading = true;
            vm.detail = null;

            vm.$onInit = load;

            vm.reload = function () { vm.filters.page = 1; load(); };
            vm.goTo = function (page) { vm.filters.page = page; load(); };

            vm.open = function (sale) {
                vm.detail = { loading: true, sale: sale, voiding: false, reason: '' };
                Api.sale(sale.id).then(function (res) {
                    vm.detail.sale = res.data;
                    vm.detail.loading = false;
                });
            };

            /** Mirrors SalePolicy::void on the server. */
            vm.canVoid = function (sale) {
                var user = Session.user();
                if (!sale || sale.status !== 'completed') { return false; }
                return user.role === 'admin' || (user.role === 'manager' && sale.branch && sale.branch.id === user.branch_id);
            };

            vm.confirmVoid = function () {
                var d = vm.detail;
                d.busy = true;
                d.error = null;

                Api.voidSale(d.sale.id, d.reason)
                    .then(function (res) {
                        d.sale = res.data;
                        d.voiding = false;
                        Toast.success(res.data.invoice_no + ' voided. Stock and points have been reversed.');
                        load();
                    })
                    .catch(function (err) { d.error = Api.errorMessage(err); })
                    .finally(function () { d.busy = false; });
            };

            function load() {
                vm.loading = true;
                Api.sales({
                    search: vm.filters.search || undefined,
                    status: vm.filters.status || undefined,
                    from: toDate(vm.filters.from),
                    to: toDate(vm.filters.to),
                    page: vm.filters.page
                })
                    .then(function (res) { vm.rows = res.data; vm.meta = res.meta; })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            }
        }]
    });
})();
