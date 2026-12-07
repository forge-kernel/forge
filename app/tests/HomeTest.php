<?php

declare(strict_types=1);

namespace App\Tests;

use Modules\ForgeTesting\Attributes\Group;
use Modules\ForgeTesting\Attributes\Test;
use Modules\ForgeTesting\TestCase;

#[Group("http")]
final class HomeTest extends TestCase
{
  #[Test("Home / route is working")]
  public function home_route_is_ok(): void
  {
    $response = $this->get("/");
    $this->assertHttpStatus(200, $response);
  }

  #[Test("POST /languages returns the language switcher fragment")]
  public function languages_route_is_ok(): void
  {
    $response = $this->post("/languages", $this->withCsrf());
    $this->assertHttpStatus(200, $response);
  }
}
