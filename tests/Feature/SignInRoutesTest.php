<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Zekini\GoogleSignIn\Testing\SignInRoutesContract;

final class SignInRoutesTest extends TestCase
{
    use RefreshDatabase;
    use SignInRoutesContract;
}
