/** Sign-in page, with one-click demo accounts for each role. */
(function () {
    'use strict';

    angular.module('retailHub').component('loginPage', {
        templateUrl: 'app/components/login.html',
        controller: ['$rootScope', '$location', 'Api', 'Session', 'Toast',
            function ($rootScope, $location, Api, Session, Toast) {
                var vm = this;

                vm.form = { email: '', password: '' };
                vm.busy = false;
                vm.error = null;

                vm.demoAccounts = [
                    { label: 'Admin', hint: 'Head office, all branches', email: 'admin@retailhub.test' },
                    { label: 'Manager', hint: 'Kuala Lumpur Central', email: 'manager.klc@retailhub.test' },
                    { label: 'Cashier', hint: 'Kuala Lumpur Central', email: 'cashier.klc@retailhub.test' }
                ];

                vm.useDemo = function (account) {
                    vm.form.email = account.email;
                    vm.form.password = 'password';
                    vm.submit();
                };

                vm.submit = function () {
                    if (vm.busy) { return; }
                    vm.busy = true;
                    vm.error = null;

                    Api.login(vm.form.email, vm.form.password)
                        .then(function (res) {
                            Session.start(res.token, res.user, res.expires_at);
                            $rootScope.$emit('rh:signed-in');
                            Toast.success('Welcome back, ' + res.user.name.split(' ')[0] + '.');
                            $location.path(res.user.role === 'cashier' ? '/pos' : '/dashboard');
                        })
                        .catch(function (err) {
                            vm.error = Api.errorMessage(err);
                            vm.form.password = '';
                        })
                        .finally(function () { vm.busy = false; });
                };
            }]
    });
})();
