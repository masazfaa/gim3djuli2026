<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
// --- ROUTES MANAGE DATA (CRUD) ---
$routes->get('/manage', 'Manage::index');

// Create
$routes->post('/manage/save_geoserver', 'Manage::saveGeoserver');
$routes->post('/manage/save_terrain', 'Manage::saveTerrain');
$routes->post('/manage/save_3dtiles', 'Manage::save3DTiles');
$routes->post('/manage/save_model', 'Manage::saveModel');

// Update
$routes->post('/manage/update_geoserver/(:num)', 'Manage::updateGeoserver/$1');
$routes->post('/manage/update_terrain/(:num)', 'Manage::updateTerrain/$1');
$routes->post('/manage/update_3dtiles/(:num)', 'Manage::update3DTiles/$1');
$routes->post('/manage/update_model/(:num)', 'Manage::updateModel/$1');

// Delete
$routes->get('/manage/delete_geoserver/(:num)', 'Manage::deleteGeoserver/$1');
$routes->get('/manage/delete_terrain/(:num)', 'Manage::deleteTerrain/$1');
$routes->get('/manage/delete_3dtiles/(:num)', 'Manage::delete3DTiles/$1');
$routes->get('/manage/delete_model/(:num)', 'Manage::deleteModel/$1');