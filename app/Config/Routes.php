<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('health', 'Health::index');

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