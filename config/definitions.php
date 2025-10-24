<?php

use App\Database;
use App\Services\LoggerService;
use App\Repositories\ExcelImportRepository;
use App\Services\ExcelService;
use App\Controllers\ExcelImportController;
use App\Services\ExcelFileService;
use Psr\Container\ContainerInterface;

return [

    Database::class => function() {

        return new Database(host: 'localhost',
            name: 'product_db',
            user: 'root',
            password: 'Sboy1379!#&(');
    },


    LoggerService::class => function() {
        return new LoggerService();
    },

    // Add Excel import services
    ExcelImportRepository::class => function(ContainerInterface $c) {
        return new ExcelImportRepository(
            $c->get(Database::class),
            $c->get(LoggerService::class)
        );
    },

    ExcelService::class => function(ContainerInterface $c) {
        return new ExcelService(
            $c->get(LoggerService::class)
        );
    },
    // Add the new ExcelFileService
    ExcelFileService::class => function(ContainerInterface $c) {
        return new ExcelFileService(
            $c->get(LoggerService::class)
        );
    },

    ExcelImportController::class => function(ContainerInterface $c) {
        return new ExcelImportController(
            $c->get(ExcelImportRepository::class),
            $c->get(ExcelService::class),
            $c->get(ExcelFileService::class),
            $c->get(LoggerService::class)
        );
    }
];

