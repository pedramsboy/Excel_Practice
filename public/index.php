<?php

declare(strict_types=1);

use Slim\Factory\AppFactory;
use DI\ContainerBuilder;
use Slim\Handlers\Strategies\RequestResponseArgs;


// Increase memory limit for large Excel files
ini_set('memory_limit', '1024M');
ini_set('max_execution_time', '300');
ini_set('max_input_time', '300');
ini_set('post_max_size', '100M');
ini_set('upload_max_filesize', '100M');

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT. '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$builder = new ContainerBuilder;
$container = $builder->addDefinitions(APP_ROOT.'/config/definitions.php')->build();
AppFactory::setContainer($container);
$app = AppFactory::create();


$collector=$app->getRouteCollector();
$collector->setDefaultInvocationStrategy(new RequestResponseArgs);

$app->addBodyParsingMiddleware();

$app->addErrorMiddleware(true, true, true);

require APP_ROOT.'/config/routes.php';

$app->run();
