<?php

use Illuminate\Support\Facades\Route;

// The whole UI is an AngularJS single-page app; Laravel serves the shell page
// and everything else happens through /api.
Route::view('/', 'app')->name('app');
