/**
 * Point of sale.
 *
 * The cart shows estimated totals so the cashier can talk to the customer,
 * but the server recalculates everything from its own prices at checkout.
 */
(function () {
    'use strict';

    var TIER_MULTIPLIER = { silver: 1, gold: 1.5, platinum: 2 };

    angular.module('retailHub').component('posPage', {
        templateUrl: 'app/components/pos.html',
        controller: ['$timeout', 'Api', 'Session', 'Toast', function ($timeout, Api, Session, Toast) {
            var vm = this;
            var searchTimer = null;

            vm.session = Session;
            vm.query = '';
            vm.categoryId = null;
            vm.products = [];
            vm.categories = [];
            vm.loadingProducts = false;

            vm.cart = [];                 // [{ product, quantity }]
            vm.member = null;
            vm.memberQuery = '';
            vm.memberError = null;
            vm.newMember = null;          // inline registration form
            vm.redeemPoints = 0;
            vm.paymentMethod = 'card';
            vm.cashTendered = null;
            vm.busy = false;
            vm.receipt = null;

            vm.$onInit = function () {
                if (!vm.canSell()) { return; }
                Api.categories().then(function (res) { vm.categories = res.data; });
                loadProducts();
            };

            /** Admins must pick a branch first; staff always sell in their own branch. */
            vm.canSell = function () { return !!Session.branchId(); };

            /* ---------- Product search ---------- */

            vm.onQueryChange = function () {
                $timeout.cancel(searchTimer);
                searchTimer = $timeout(loadProducts, 250);
            };

            vm.setCategory = function (id) {
                vm.categoryId = id;
                loadProducts();
            };

            /** Enter in the search box: treat it as a barcode/SKU scan first. */
            vm.onSearchEnter = function () {
                var code = vm.query.trim();
                if (!code) { return; }

                Api.lookupProduct(code)
                    .then(function (res) {
                        vm.add(res.data);
                        vm.query = '';
                        loadProducts();
                    })
                    .catch(function () {
                        if (vm.products.length === 1) {
                            vm.add(vm.products[0]);
                            vm.query = '';
                            loadProducts();
                        }
                    });
            };

            function loadProducts() {
                vm.loadingProducts = true;
                Api.products({ search: vm.query || undefined, category_id: vm.categoryId || undefined, per_page: 24 })
                    .then(function (res) { vm.products = res.data; })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loadingProducts = false; });
            }

            /* ---------- Cart ---------- */

            function lineFor(product) {
                return vm.cart.filter(function (l) { return l.product.id === product.id; })[0];
            }

            vm.available = function (product) {
                return product.stock ? product.stock.quantity : 0;
            };

            vm.inCart = function (product) {
                var line = lineFor(product);
                return line ? line.quantity : 0;
            };

            vm.add = function (product) {
                var line = lineFor(product);
                var have = line ? line.quantity : 0;

                if (have + 1 > vm.available(product)) {
                    Toast.error('Only ' + vm.available(product) + ' × ' + product.name + ' in stock.');
                    return;
                }
                if (line) {
                    line.quantity++;
                } else {
                    vm.cart.push({ product: product, quantity: 1 });
                }
                clampRedeem();
            };

            vm.decrease = function (line) {
                line.quantity--;
                if (line.quantity <= 0) { vm.remove(line); }
                clampRedeem();
            };

            vm.remove = function (line) {
                vm.cart.splice(vm.cart.indexOf(line), 1);
                clampRedeem();
            };

            vm.clearCart = function () {
                vm.cart = [];
                vm.redeemPoints = 0;
                vm.cashTendered = null;
            };

            /* ---------- Totals (all in sen, to avoid floating-point errors) ---------- */

            function sen(ringgit) { return Math.round(Number(ringgit) * 100); }

            vm.itemCount = function () {
                return vm.cart.reduce(function (n, l) { return n + l.quantity; }, 0);
            };
            vm.subtotalSen = function () {
                return vm.cart.reduce(function (sum, l) { return sum + sen(l.product.price) * l.quantity; }, 0);
            };
            vm.discountSen = function () { return Math.max(0, Math.floor(vm.redeemPoints || 0)); };   // 1 point = 1 sen
            vm.totalSen = function () { return Math.max(0, vm.subtotalSen() - vm.discountSen()); };
            vm.pointsToEarn = function () {
                if (!vm.member) { return 0; }
                return Math.floor(Math.floor(vm.totalSen() / 100) * (TIER_MULTIPLIER[vm.member.tier] || 1));
            };
            vm.maxRedeemable = function () {
                return vm.member ? Math.min(vm.member.points_balance, vm.subtotalSen()) : 0;
            };
            vm.changeDue = function () {
                if (vm.paymentMethod !== 'cash' || !vm.cashTendered) { return null; }
                return sen(vm.cashTendered) - vm.totalSen();
            };

            function clampRedeem() {
                if (vm.redeemPoints > vm.maxRedeemable()) { vm.redeemPoints = vm.maxRedeemable(); }
            }
            vm.clampRedeem = clampRedeem;
            vm.useMaxPoints = function () { vm.redeemPoints = vm.maxRedeemable(); };

            /* ---------- Loyalty member ---------- */

            vm.findMember = function () {
                var q = vm.memberQuery.trim();
                if (!q) { return; }
                vm.memberError = null;

                Api.lookupMember(q)
                    .then(function (res) {
                        vm.member = res.data;
                        vm.memberQuery = '';
                    })
                    .catch(function (err) {
                        vm.memberError = err.status === 404 ? 'No member found for "' + q + '".' : Api.errorMessage(err);
                    });
            };

            vm.removeMember = function () {
                vm.member = null;
                vm.redeemPoints = 0;
            };

            vm.startRegistration = function () {
                vm.newMember = { name: '', phone: /^[\d\s+-]+$/.test(vm.memberQuery) ? vm.memberQuery : '', email: '' };
                vm.memberError = null;
            };

            vm.register = function () {
                Api.createMember(vm.newMember)
                    .then(function (res) {
                        vm.member = res.data;
                        vm.newMember = null;
                        vm.memberQuery = '';
                        Toast.success('Member ' + res.data.member_no + ' registered.');
                    })
                    .catch(function (err) { vm.memberError = Api.errorMessage(err); });
            };

            /* ---------- Checkout ---------- */

            vm.canCheckout = function () {
                if (!vm.cart.length || vm.busy) { return false; }
                if (vm.paymentMethod === 'cash' && vm.cashTendered && vm.changeDue() < 0) { return false; }
                return true;
            };

            vm.checkout = function () {
                if (!vm.canCheckout()) { return; }
                vm.busy = true;

                Api.checkout({
                    items: vm.cart.map(function (l) { return { product_id: l.product.id, quantity: l.quantity }; }),
                    payment_method: vm.paymentMethod,
                    member_id: vm.member ? vm.member.id : null,
                    redeem_points: vm.member ? vm.discountSen() : 0
                })
                    .then(function (res) {
                        vm.receipt = res.data;
                        vm.receipt.cashTendered = vm.paymentMethod === 'cash' ? vm.cashTendered : null;
                        vm.receipt.change = vm.changeDue();
                        Toast.success('Sale ' + res.data.invoice_no + ' completed.');
                        loadProducts();   // refresh stock levels on the tiles
                    })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.busy = false; });
            };

            vm.newSale = function () {
                vm.receipt = null;
                vm.clearCart();
                vm.member = null;
                vm.paymentMethod = 'card';
            };

            vm.print = function () { window.print(); };
        }]
    });
})();
