<?php

declare(strict_types=1);

namespace Modules\ForgeTesting;

use Modules\ForgeTesting\Attributes\AfterEach;
use Modules\ForgeTesting\Attributes\BeforeEach;
use Modules\ForgeTesting\Traits\Assertions;
use Modules\ForgeTesting\Traits\CacheTesting;
use Modules\ForgeTesting\Traits\DatabaseTesting;
use Modules\ForgeTesting\Traits\HttpTesting;
use Modules\ForgeTesting\Traits\PerformanceTesting;
use RuntimeException;

abstract class TestCase
{
  use Assertions;

  use DatabaseTesting;
  use PerformanceTesting;
  use HttpTesting;
  use CacheTesting;

  #[BeforeEach]
  public function setup(): void
  {
    // Setup logic can be added here if needed
  }

  #[AfterEach]
  public function tearDown(): void
  {
  }

  protected function markTestIncomplete(string $message = ""): void
  {
    throw new RuntimeException("TEST_INCOMPLETE: $message");
  }

  protected function markTestSkipped(string $message = ""): void
  {
    throw new RuntimeException("TEST_SKIPPED: $message");
  }
}
