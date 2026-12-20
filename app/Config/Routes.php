<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('health', 'Health::index');

// CODE-05: public catalog (server-rendered first page, Ajax via /api/catalog).
// Figma has no separate home screen: MH01 Catalog is the entry point.
$routes->get('/', 'Catalog::index');
$routes->get('san-pham', 'Catalog::index');
$routes->get('san-pham/(:segment)', 'Catalog::show/$1');
$routes->get('api/catalog', 'Api\Catalog::index');

// Authentication & Customer account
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

// B2B Wholesale Profile & Verification (Guest & Customer)
$routes->get('b2b/register', 'B2bController::registerForm');
$routes->post('b2b/register', 'B2bController::submit');
$routes->get('b2b/my-profiles', 'B2bController::myProfiles', ['filter' => 'auth']);
$routes->get('b2b/verify', 'B2bController::guestVerifyForm');
$routes->post('b2b/send-otp', 'B2bController::sendGuestOtp');
$routes->post('b2b/verify-otp', 'B2bController::verifyGuestOtp');
$routes->post('b2b/profiles/(:num)/resubmit', 'B2bController::resubmit/$1');
$routes->get('b2b/profiles/(:num)/document', 'B2bController::downloadDocument/$1');
$routes->post('b2b/check-eligibility', 'B2bController::checkEligibility');

// CODE-08: Gio hang
$routes->group('api/cart', ['filter' => 'csrf'], function ($routes) {
    $routes->get('', 'Cart::index');
    $routes->post('add', 'Cart::add');
    $routes->post('update', 'Cart::update');
    $routes->post('remove', 'Cart::remove');
    $routes->post('clear', 'Cart::clear');
});

$routes->get('gio-hang', 'Cart::page');

// CODE-11: Checkout (MH04) và kết quả đặt hàng
$routes->get('thanh-toan', 'Checkout::index');
$routes->post('thanh-toan', 'Checkout::place');
$routes->get('dat-hang/thanh-cong/(:segment)', 'Checkout::success/$1');
