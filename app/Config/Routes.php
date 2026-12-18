<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('health', 'Health::index');
// CODE-08: Gio hang
$routes->group('api/cart', ['filter' => 'csrf'], function ($routes) {
    $routes->get('', 'Cart::index');
    $routes->post('add', 'Cart::add');
    $routes->post('update', 'Cart::update');
    $routes->post('remove', 'Cart::remove');
    $routes->post('clear', 'Cart::clear');
});

$routes->get('gio-hang', 'Cart::page');