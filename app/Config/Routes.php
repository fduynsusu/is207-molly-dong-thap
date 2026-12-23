<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('health', 'Health::index');

// CODE-05: public catalog (server-rendered first page, Ajax via /api/catalog).
$routes->get('/', 'Catalog::index');
$routes->get('san-pham', 'Catalog::index');
$routes->get('san-pham/(:segment)', 'Catalog::show/$1');
$routes->get('api/catalog', 'Api\Catalog::index');

// CODE-24: Guest/Customer support chat and staff handoff.
$routes->get('api/support', 'SupportChatController::history');
$routes->post('api/support/messages', 'SupportChatController::send');
$routes->post('api/support/handoff', 'SupportChatController::handoff');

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
    $routes->get('stocks', 'AdminStockController::index', ['filter' => 'farm_scope']);
    $routes->post('stocks/adjust', 'AdminStockController::adjust', ['filter' => 'farm_scope']);
    $routes->get('allocations', 'AdminAllocationController::index');
    $routes->get('allocations/(:num)', 'AdminAllocationController::show/$1');
    $routes->post('allocations/(:num)/confirm', 'AdminAllocationController::confirm/$1');
    $routes->post('allocations/(:num)/reject', 'AdminAllocationController::reject/$1');
    $routes->get('fulfillment', 'AdminFulfillmentController::index');
    $routes->get('fulfillment/(:num)', 'AdminFulfillmentController::show/$1');
    $routes->post('fulfillment/(:num)/prepare', 'AdminFulfillmentController::prepare/$1');
    $routes->post('fulfillment/(:num)/handover', 'AdminFulfillmentController::handover/$1');
    $routes->get('support', 'AdminSupportController::index');
    $routes->get('support/(:num)', 'AdminSupportController::show/$1');
    $routes->post('support/(:num)/reply', 'AdminSupportController::reply/$1');
    $routes->post('support/(:num)/status', 'AdminSupportController::status/$1');
});

$routes->group('admin/support/knowledge', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->post('create', 'AdminSupportController::addKnowledge');
    $routes->post('(:num)/approve', 'AdminSupportController::approveKnowledge/$1');
});

$routes->group('admin/fulfillment', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->post('(:num)/deliver', 'AdminFulfillmentController::deliver/$1');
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

// CODE-13: Chi tiết đơn phía người mua, báo chuyển cọc (P2)
$routes->get('don-hang/(:segment)', 'OrderController::show/$1');
$routes->post('don-hang/(:segment)/bao-chuyen-coc', 'OrderController::declareDeposit/$1');

// CODE-13: Admin tổng chốt phí (P1), xác minh khoản thu (P3), ghi thu phần còn lại (P4), cảnh báo 12h (S4)
$routes->group('admin/payments', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->get('/', 'AdminPaymentController::index');
    $routes->get('(:num)', 'AdminPaymentController::show/$1');
    $routes->post('(:num)/coordinates', 'AdminPaymentController::coordinates/$1');
    $routes->post('(:num)/confirm-fee', 'AdminPaymentController::confirmFee/$1');
    $routes->post('(:num)/balance', 'AdminPaymentController::balance/$1');
    $routes->post('(:num)/continue', 'AdminPaymentController::continueOverdue/$1');
    $routes->post('verify/(:num)', 'AdminPaymentController::verify/$1');
    $routes->get('proof/(:num)', 'AdminPaymentController::proof/$1');
});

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
// CODE-16: F14 in đơn (Admin tổng) và phiếu chuẩn bị theo trại (farm_scope chặn Admin trại xem trại khác)
$routes->get('admin/orders/(:num)/print', 'AdminPrintController::order/$1', ['filter' => 'role:SUPER_ADMIN']);
$routes->get('admin/orders/(:num)/farms/(:num)/prep-sheet', 'AdminPrintController::farmSheet/$1/$2', ['filter' => ['role:FARM_ADMIN,SUPER_ADMIN', 'farm_scope']]);
// CODE-18: Hủy đơn và hoàn tồn
$routes->group(
    'admin/cancellations',
    ['filter' => 'role:FARM_ADMIN,SUPER_ADMIN'],
    static function (RouteCollection $routes): void {
        $routes->get('/', 'AdminCancellationController::index');

        $routes->get(
            '(:num)',
            'AdminCancellationController::show/$1'
        );

        $routes->post(
            '(:num)/cancel',
            'AdminCancellationController::cancel/$1'
        );

        $routes->post(
            '(:num)/restore/(:num)',
            'AdminCancellationController::restore/$1/$2'
        );
    }
);

// CODE-18: Chỉ Admin tổng xác nhận hoàn tiền
$routes->post(
    'admin/cancellations/(:num)/refund/(:num)',
    'AdminCancellationController::refund/$1/$2',
    ['filter' => 'role:SUPER_ADMIN']
);

// CODE-21: Admin statistics
$routes->get(
    'admin/statistics',
    'AdminStatisticsController::index',
    ['filter' => 'role:FARM_ADMIN,SUPER_ADMIN']
);

$routes->group('admin/fulfillment', ['filter' => 'role:SUPER_ADMIN'], static function (RouteCollection $routes): void {
    $routes->post('(:num)/deliver', 'AdminFulfillmentController::deliver/$1');
});
