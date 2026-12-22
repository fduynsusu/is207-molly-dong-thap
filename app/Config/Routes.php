<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('health', 'Health::index');

// CODE-05: Public catalog
$routes->get('/', 'Catalog::index');
$routes->get('san-pham', 'Catalog::index');
$routes->get('san-pham/(:segment)', 'Catalog::show/$1');
$routes->get('api/catalog', 'Api\Catalog::index');

// CODE-06: Authentication & Customer account
$routes->get('register', 'AuthController::registerForm');
$routes->post('register', 'AuthController::register');
$routes->get('login', 'AuthController::loginForm');
$routes->post('login', 'AuthController::login');
$routes->post('logout', 'AuthController::logout', ['filter' => 'auth']);

$routes->group('account', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('profile', 'ProfileController::index');
    $routes->post('profile', 'ProfileController::update');
});

$routes->group('admin', ['filter' => 'role:FARM_ADMIN,SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->get('/', 'AdminController::index');
    $routes->get('farms/(:num)', 'AdminController::farm/$1', ['filter' => 'farm_scope']);
});

$routes->group('admin/b2b', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->get('/', 'AdminB2bController::index');
    $routes->post('(:num)/review', 'AdminB2bController::review/$1');
    $routes->get('(:num)/document', 'AdminB2bController::document/$1');
});

// CODE-10: B2B Wholesale Profile & Verification
$routes->get('b2b/register', 'B2bController::registerForm');
$routes->post('b2b/register', 'B2bController::submit');
$routes->get('b2b/my-profiles', 'B2bController::myProfiles', ['filter' => 'auth']);
$routes->get('b2b/verify', 'B2bController::guestVerifyForm');
$routes->post('b2b/send-otp', 'B2bController::sendGuestOtp');
$routes->post('b2b/verify-otp', 'B2bController::verifyGuestOtp');
$routes->post('b2b/profiles/(:num)/resubmit', 'B2bController::resubmit/$1');
$routes->get('b2b/profiles/(:num)/document', 'B2bController::downloadDocument/$1');
$routes->post('b2b/check-eligibility', 'B2bController::checkEligibility');

// CODE-08: Shopping cart
$routes->group('api/cart', ['filter' => 'csrf'], function ($routes) {
    $routes->get('', 'Cart::index');
    $routes->post('add', 'Cart::add');
    $routes->post('update', 'Cart::update');
    $routes->post('remove', 'Cart::remove');
    $routes->post('clear', 'Cart::clear');
});

$routes->get('gio-hang', 'Cart::page');

// CODE-11: Checkout and order result
$routes->get('thanh-toan', 'Checkout::index');
$routes->post('thanh-toan', 'Checkout::place');
$routes->get('dat-hang/thanh-cong/(:segment)', 'Checkout::success/$1');

// CODE-14: Guest order lookup
$routes->get(
    'orders/lookup',
    'OrderLookupController::index'
);

$routes->post(
    'orders/lookup',
    'OrderLookupController::lookup',
    ['filter' => 'csrf']
);

$routes->get(
    'orders/resend',
    'OrderLookupController::resendForm'
);

$routes->post(
    'orders/resend',
    'OrderLookupController::resend',
    ['filter' => 'csrf']
);
// CODE-14: Customer order history and detail
$routes->group('account', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('orders', 'CustomerOrderController::index');
    $routes->get('orders/(:segment)', 'CustomerOrderController::detail/$1');
});