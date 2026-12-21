<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('health', 'Health::index');

// CODE-05: public catalog (server-rendered first page, Ajax via /api/catalog).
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
    $routes->get('stocks', 'AdminStockController::index', ['filter' => 'farm_scope']);
    $routes->post('stocks/adjust', 'AdminStockController::adjust', ['filter' => 'farm_scope']);
    $routes->get('allocations', 'AdminAllocationController::index');
    $routes->get('allocations/(:num)', 'AdminAllocationController::show/$1');
    $routes->post('allocations/(:num)/confirm', 'AdminAllocationController::confirm/$1');
    $routes->post('allocations/(:num)/reject', 'AdminAllocationController::reject/$1');
});

$routes->group('admin/allocations', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->post('(:num)/coordinate', 'AdminAllocationController::coordinate/$1');
    $routes->post('(:num)/exception-change', 'AdminAllocationController::exceptionChange/$1');
});

$routes->group('admin/catalog', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->get('/', 'AdminCatalogController::index');
    $routes->post('categories', 'AdminCatalogController::storeCategory');
    $routes->post('categories/(:num)', 'AdminCatalogController::updateCategory/$1');
    $routes->post('products', 'AdminCatalogController::storeProduct');
    $routes->post('products/(:num)', 'AdminCatalogController::updateProduct/$1');
    $routes->post('products/(:num)/toggle', 'AdminCatalogController::toggleProduct/$1');
    $routes->post('products/(:num)/images', 'AdminCatalogController::uploadImage/$1');
    $routes->post('images/(:num)/delete', 'AdminCatalogController::deleteImage/$1');
    $routes->post('products/(:num)/skus', 'AdminCatalogController::storeSku/$1');
    $routes->post('skus/(:num)', 'AdminCatalogController::updateSku/$1');
    $routes->post('skus/(:num)/toggle', 'AdminCatalogController::toggleSku/$1');
    $routes->get('import', 'AdminCatalogController::importForm');
    $routes->post('import/catalog', 'AdminCatalogController::importCatalog');
    $routes->post('import/stocks', 'AdminCatalogController::importStocks');
    $routes->get('import/sample-catalog', 'AdminCatalogController::downloadSampleCatalogCsv');
    $routes->get('import/sample-stocks', 'AdminCatalogController::downloadSampleStocksCsv');
});
