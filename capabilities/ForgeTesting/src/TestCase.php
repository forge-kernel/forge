<?php

declare(strict_types=1);

namespace Capability\ForgeTesting;

use Capability\ForgeTesting\Attributes\AfterEach;
use Capability\ForgeTesting\Attributes\BeforeEach;
use Capability\ForgeTesting\Traits\Assertions;
use Capability\ForgeTesting\Traits\CacheTesting;
use Capability\ForgeTesting\Traits\DatabaseTesting;
use Capability\ForgeTesting\Traits\HttpTesting;
use Capability\ForgeTesting\Traits\PerformanceTesting;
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
