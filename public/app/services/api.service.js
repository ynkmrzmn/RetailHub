/**
 * Api: one place for every call to the Laravel backend.
 * Components never build URLs themselves.
 */
(function () {
    'use strict';

    angular.module('retailHub').factory('Api', ['$http', 'Session', function ($http, Session) {
        var BASE = 'api/';

        function data(response) { return response.data; }

        /** Adds the admin's selected branch to a query, unless one is given. */
        function withBranch(params) {
            params = angular.extend({}, params);
            if (params.branch_id === undefined && Session.branchId()) {
                params.branch_id = Session.branchId();
            }
            return params;
        }

        function get(path, params, scoped) {
            return $http.get(BASE + path, { params: scoped === false ? params : withBranch(params) }).then(data);
        }

        function post(path, body) {
            return $http.post(BASE + path, body).then(data);
        }

        return {
            login: function (email, password) { return post('login', { email: email, password: password }); },
            logout: function () { return post('logout', {}); },

            branches: function () { return get('branches', {}, false); },
            categories: function () { return get('categories', {}, false); },
            dashboard: function () { return get('dashboard'); },

            products: function (params) { return get('products', params); },
            lookupProduct: function (code) { return get('products/lookup', { code: code }); },
            createProduct: function (product) { return post('products', product); },
            updateProduct: function (id, product) { return $http.put(BASE + 'products/' + id, product).then(data); },

            inventory: function (params) { return get('inventory', params); },
            movements: function (stockId) { return get('inventory/' + stockId + '/movements', {}, false); },
            restock: function (stockId, body) { return post('inventory/' + stockId + '/restock', body); },
            adjustStock: function (stockId, body) { return post('inventory/' + stockId + '/adjust', body); },

            members: function (params) { return get('members', params, false); },
            member: function (id) { return get('members/' + id, {}, false); },
            lookupMember: function (q) { return get('members/lookup', { q: q }, false); },
            createMember: function (member) { return post('members', member); },

            sales: function (params) { return get('sales', params); },
            sale: function (id) { return get('sales/' + id, {}, false); },
            checkout: function (body) {
                if (Session.isAdmin()) { body.branch_id = Session.branchId(); }
                return post('sales', body);
            },
            voidSale: function (id, reason) { return post('sales/' + id + '/void', { reason: reason }); },

            auditLogs: function (params) { return get('audit-logs', params); },

            /** Turns a Laravel error response into one readable sentence. */
            errorMessage: function (response) {
                var d = response && response.data;
                if (d && d.errors) {
                    var first = Object.keys(d.errors)[0];
                    return d.errors[first][0];
                }
                if (d && d.message) { return d.message; }
                if (response && response.status === -1) { return 'Cannot reach the server. Check your connection.'; }
                return 'Something went wrong. Please try again.';
            }
        };
    }]);
})();
