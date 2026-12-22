<!DOCTYPE html>
{{--
    RetailHub single-page app shell.
    ng-csp: AngularJS runs without eval() so a strict Content Security Policy works.
    ng-strict-di: every injection is annotated, so the code survives minification.
--}}
<html lang="en" ng-app="retailHub" ng-csp ng-strict-di>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RetailHub · Store Operations</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('vendor/angular-csp.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <rh-shell></rh-shell>

    <noscript>RetailHub needs JavaScript to run.</noscript>

    <script src="{{ asset('vendor/angular.min.js') }}"></script>
    <script src="{{ asset('vendor/angular-route.min.js') }}"></script>
    <script src="{{ asset('vendor/chart.umd.js') }}"></script>

    <script src="{{ asset('app/app.js') }}"></script>
    <script src="{{ asset('app/services/session.service.js') }}"></script>
    <script src="{{ asset('app/services/api.service.js') }}"></script>
    <script src="{{ asset('app/services/toast.service.js') }}"></script>
    <script src="{{ asset('app/shared.js') }}"></script>
    <script src="{{ asset('app/components/shell.component.js') }}"></script>
    <script src="{{ asset('app/components/login.component.js') }}"></script>
    <script src="{{ asset('app/components/dashboard.component.js') }}"></script>
    <script src="{{ asset('app/components/pos.component.js') }}"></script>
    <script src="{{ asset('app/components/inventory.component.js') }}"></script>
    <script src="{{ asset('app/components/products.component.js') }}"></script>
    <script src="{{ asset('app/components/members.component.js') }}"></script>
    <script src="{{ asset('app/components/sales.component.js') }}"></script>
    <script src="{{ asset('app/components/audit.component.js') }}"></script>
</body>
</html>
