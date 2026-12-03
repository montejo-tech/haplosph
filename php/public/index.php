<?php
declare(strict_types=1);

$src = dirname(__DIR__) . '/src';
require $src . '/Core.php';
require $src . '/View.php';
require $src . '/Bookings.php';
require $src . '/Accounts.php';
require $src . '/Customer.php';
require $src . '/Technician.php';
require $src . '/Admin.php';
require $src . '/Router.php';

dispatch();
