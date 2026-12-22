/** Toast: small pop-up messages in the corner ("Sale completed", errors). */
(function () {
    'use strict';

    angular.module('retailHub').factory('Toast', ['$timeout', function ($timeout) {
        var toasts = [];
        var nextId = 1;

        function show(type, text) {
            var toast = { id: nextId++, type: type, text: text };
            toasts.push(toast);
            $timeout(function () { dismiss(toast); }, type === 'error' ? 6000 : 3500);
        }

        function dismiss(toast) {
            var i = toasts.indexOf(toast);
            if (i !== -1) { toasts.splice(i, 1); }
        }

        return {
            list: toasts,
            success: function (text) { show('success', text); },
            error: function (text) { show('error', text); },
            info: function (text) { show('info', text); },
            dismiss: dismiss
        };
    }]);
})();
