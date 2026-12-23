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
