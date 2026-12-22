/**
 * Session: the signed-in user, their API token and (for admins) the branch
 * they are working in.
 *
 * Stored in sessionStorage rather than localStorage, so the token is wiped
 * when the browser tab is closed. That matters on shared counter PCs.
 */
(function () {
    'use strict';

    angular.module('retailHub').factory('Session', ['$window', function ($window) {
        var store = $window.sessionStorage;
        var KEY = 'retailhub.session';
        var state = read();

        function read() {
            try {
                return JSON.parse(store.getItem(KEY)) || {};
            } catch (e) {
                return {};
            }
        }

        function write() {
            store.setItem(KEY, JSON.stringify(state));
        }

        return {
            start: function (token, user, expiresAt) {
                state = { token: token, user: user, expiresAt: expiresAt, branchId: user.branch_id || null };
                write();
            },
            clear: function () {
                state = {};
                store.removeItem(KEY);
            },
            token: function () { return state.token; },
            user: function () { return state.user; },
            isLoggedIn: function () {
                if (!state.token) { return false; }
                if (state.expiresAt && new Date(state.expiresAt) <= new Date()) {
                    this.clear();
                    return false;
                }
                return true;
            },
            hasRole: function () {
                var roles = Array.prototype.slice.call(arguments);
                return !!state.user && roles.indexOf(state.user.role) !== -1;
            },
            isAdmin: function () { return !!state.user && state.user.role === 'admin'; },

            /** Branch currently in use. Fixed for staff; chosen in the top bar by admins (null = all). */
            branchId: function () { return state.branchId || null; },
            setBranchId: function (id) {
                state.branchId = id ? Number(id) : null;
                write();
            }
        };
    }]);
})();
