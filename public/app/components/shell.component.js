/**
 * App layout: sidebar navigation, top bar (branch picker, user menu) and the
 * routed page in the middle.
 */
(function () {
    'use strict';

    angular.module('retailHub').component('rhShell', {
        templateUrl: 'app/components/shell.html',
        controller: ['$rootScope', '$location', '$route', 'ROUTES', 'Session', 'Api', 'Toast',
            function ($rootScope, $location, $route, ROUTES, Session, Api, Toast) {
                var vm = this;

                vm.session = Session;
                vm.toasts = Toast.list;
                vm.dismiss = Toast.dismiss;
                vm.branches = [];
                vm.navOpen = false;

                vm.$onInit = function () {
                    if (Session.isLoggedIn()) { loadBranches(); }

                    // After signing in, the branch list needs loading for the first time.
                    $rootScope.$on('rh:signed-in', loadBranches);
                    $rootScope.$on('$routeChangeSuccess', function () { vm.navOpen = false; });
                };

                vm.loggedIn = function () { return Session.isLoggedIn(); };

                vm.navItems = function () {
                    var user = Session.user();
                    if (!user) { return []; }
                    return ROUTES.filter(function (r) { return r.roles.indexOf(user.role) !== -1; });
                };

                vm.isActive = function (path) { return $location.path() === path; };

                vm.selectedBranch = { id: Session.branchId() };

                vm.changeBranch = function () {
                    Session.setBranchId(vm.selectedBranch.id);
                    $route.reload();
                };

                vm.branchName = function () {
                    var user = Session.user();
                    return user && user.branch ? user.branch.name : 'All branches';
                };

                vm.initials = function () {
                    var name = (Session.user() || {}).name || '';
                    return name.split(' ').slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase();
                };

                vm.logout = function () {
                    Api.logout().catch(angular.noop).finally(function () {
                        Session.clear();
                        vm.branches = [];
                        $location.path('/login');
                        Toast.info('You have been signed out.');
                    });
                };

                function loadBranches() {
                    vm.selectedBranch.id = Session.branchId();
                    Api.branches().then(function (res) { vm.branches = res.data; });
                }
            }]
    });
})();
