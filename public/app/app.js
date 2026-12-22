/**
 * RetailHub AngularJS application: module, routes and route guard.
 *
 * Each route lists the roles allowed to open it. The guard here only hides
 * pages; the real permission checks happen in the Laravel API.
 */
(function () {
    'use strict';

    var ALL = ['admin', 'manager', 'cashier'];

    angular.module('retailHub', ['ngRoute'])

        .constant('ROUTES', [
            { path: '/dashboard', title: 'Dashboard', component: 'dashboard-page', roles: ALL, icon: 'grid' },
            { path: '/pos', title: 'Point of Sale', component: 'pos-page', roles: ALL, icon: 'cart' },
            { path: '/sales', title: 'Sales', component: 'sales-page', roles: ALL, icon: 'receipt' },
            { path: '/inventory', title: 'Inventory', component: 'inventory-page', roles: ALL, icon: 'box' },
            { path: '/members', title: 'Members', component: 'members-page', roles: ALL, icon: 'users' },
            { path: '/products', title: 'Products', component: 'products-page', roles: ['admin'], icon: 'tag' },
            { path: '/audit', title: 'Audit Log', component: 'audit-page', roles: ['admin', 'manager'], icon: 'shield' }
        ])

        .config(['$routeProvider', '$httpProvider', '$compileProvider', 'ROUTES',
            function ($routeProvider, $httpProvider, $compileProvider, ROUTES) {
                $compileProvider.debugInfoEnabled(false);

                $routeProvider.when('/login', { template: '<login-page></login-page>', title: 'Sign in', isPublic: true });

                ROUTES.forEach(function (r) {
                    $routeProvider.when(r.path, {
                        template: '<' + r.component + '></' + r.component + '>',
                        title: r.title,
                        roles: r.roles
                    });
                });

                $routeProvider.otherwise({ redirectTo: '/dashboard' });

                $httpProvider.interceptors.push('authInterceptor');
            }])

        // Adds the bearer token to every API call and sends the user back to
        // the sign-in page if the token has expired or been revoked.
        .factory('authInterceptor', ['$q', '$injector', 'Session', function ($q, $injector, Session) {
            return {
                request: function (config) {
                    config.headers = config.headers || {};
                    config.headers.Accept = 'application/json';
                    if (Session.token() && config.url.indexOf('api/') === 0) {
                        config.headers.Authorization = 'Bearer ' + Session.token();
                    }
                    return config;
                },
                responseError: function (response) {
                    var deactivated = response.status === 403 && response.data &&
                        response.data.message === 'Your account has been deactivated.';
                    if (response.status === 401 || deactivated) {
                        Session.clear();
                        $injector.get('$location').path('/login');
                    }
                    return $q.reject(response);
                }
            };
        }])

        .run(['$rootScope', '$location', 'Session', function ($rootScope, $location, Session) {
            $rootScope.$on('$routeChangeStart', function (event, next) {
                if (!next || !next.$$route) { return; }
                var route = next.$$route;

                if (route.isPublic) {
                    if (Session.isLoggedIn()) { $location.path('/dashboard'); }
                    return;
                }
                if (!Session.isLoggedIn()) {
                    $location.path('/login');
                    return;
                }
                if (route.roles && route.roles.indexOf(Session.user().role) === -1) {
                    $location.path('/dashboard');
                }
            });

            $rootScope.$on('$routeChangeSuccess', function (event, current) {
                var title = current && current.$$route && current.$$route.title;
                document.title = (title ? title + ' · ' : '') + 'RetailHub';
                $rootScope.pageTitle = title;
            });
        }]);
})();
