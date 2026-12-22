<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Use synthetic credentials in PHPUnit and its concurrent worker process.
$_ENV['API_READ_TOKEN'] = str_repeat('1', 64);
$_ENV['API_WRITE_TOKEN'] = str_repeat('2', 64);
