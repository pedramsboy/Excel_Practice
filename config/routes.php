<?php

declare(strict_types=1);


use App\Controllers\ExcelImportController;
use Slim\Routing\RouteCollectorProxy;

$app->group('/api/excel', function (RouteCollectorProxy $group) {

    // Upload Excel file
    $group->post('/upload', ExcelImportController::class . ':upload');

    // Get import status
    $group->get('/import/{id:[0-9]+}/status', ExcelImportController::class . ':getStatus');

    // Get imported data (with pagination)
    $group->get('/import/{id:[0-9]+}/data', ExcelImportController::class . ':getData');

});
