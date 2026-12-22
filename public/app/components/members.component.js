/** Loyalty members: search, register and view points history. */
(function () {
    'use strict';

    angular.module('retailHub').component('membersPage', {
        templateUrl: 'app/components/members.html',
        controller: ['$timeout', 'Api', 'Session', 'Toast', function ($timeout, Api, Session, Toast) {
            var vm = this;
            var timer = null;

            vm.session = Session;
            vm.filters = { search: '', tier: '', page: 1 };
            vm.rows = [];
            vm.loading = true;
            vm.selected = null;
            vm.registering = null;

            vm.tiers = [
                { value: 'silver', label: 'Silver', rule: 'From RM 0 · 1 pt per RM 1' },
                { value: 'gold', label: 'Gold', rule: 'From RM 1,000 · 1.5 pts per RM 1' },
                { value: 'platinum', label: 'Platinum', rule: 'From RM 5,000 · 2 pts per RM 1' }
            ];

            vm.$onInit = load;

            vm.onSearch = function () {
                $timeout.cancel(timer);
                timer = $timeout(function () { vm.filters.page = 1; load(); }, 300);
            };
            vm.reload = function () { vm.filters.page = 1; load(); };
            vm.goTo = function (page) { vm.filters.page = page; load(); };

            vm.view = function (member) {
                vm.selected = { loading: true, member: member };
                Api.member(member.id).then(function (res) {
                    vm.selected = { loading: false, member: res.data };
                });
            };

            vm.register = function () { vm.registering = { form: { name: '', phone: '', email: '' } }; };

            vm.saveMember = function () {
                var r = vm.registering;
                r.busy = true;
                r.error = null;
                Api.createMember(r.form)
                    .then(function (res) {
                        Toast.success(res.data.name + ' registered as ' + res.data.member_no + '.');
                        vm.registering = null;
                        vm.reload();
                    })
                    .catch(function (err) { r.error = Api.errorMessage(err); })
                    .finally(function () { r.busy = false; });
            };

            function load() {
                vm.loading = true;
                Api.members({ search: vm.filters.search || undefined, tier: vm.filters.tier || undefined, page: vm.filters.page })
                    .then(function (res) { vm.rows = res.data; vm.meta = res.meta; })
                    .catch(function (err) { Toast.error(Api.errorMessage(err)); })
                    .finally(function () { vm.loading = false; });
            }
        }]
    });
})();
