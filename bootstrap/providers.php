<?php

declare(strict_types=1);

use App\Providers\ApiDocumentationServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    ApiDocumentationServiceProvider::class,
    FortifyServiceProvider::class,
];
