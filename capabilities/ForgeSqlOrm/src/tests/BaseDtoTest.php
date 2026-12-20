<?php

declare(strict_types=1);

namespace Capability\ForgeSqlOrm\Tests;

use Capability\ForgeTesting\Attributes\Group;
use Capability\ForgeTesting\Attributes\Test;
use Capability\ForgeTesting\TestCase;
use Capability\ForgeSqlOrm\Dto\Attributes\Sanitize;
use Capability\ForgeSqlOrm\Dto\BaseDto;

#[Group("forgesql-dto")]
final class BaseDtoTest extends TestCase
{
    #[Test('sanitize removes specified properties')]
    public function sanitize_removes_specified_properties(): void
    {
        $dummy = DummyDto::from([
            'username' => 'john_doe',
            'secret' => 'top-secret',
            'password' => '123456',
        ]);

        $clean = $dummy->sanitize();

        self::assertNull($clean->secret);
        self::assertNull($clean->password);
        self::assertSame('john_doe', $clean->username);
    }

    #[Test("Sanitize works when no Sanitize attribute is present")]
    public function sanitize_no_attribute_keeps_all_properties(): void
    {
        $dto = new class(['foo' => 'bar', 'baz' => 'qux']) extends BaseDto {
            public string $foo;
            public string $baz;

            public function __construct(array $data = [])
            {
                $this->foo = $data['foo'] ?? '';
                $this->baz = $data['baz'] ?? '';
            }
        };

        $sanitized = $dto->sanitize();

        $this->assertEquals('bar', $sanitized->foo);
        $this->assertEquals('qux', $sanitized->baz);
    }
}

#[Sanitize(properties: ["secret", "password"])]
class DummyDto extends BaseDto
{
    public string $username;
    public ?string $secret;
    public ?string $password;

    public function __construct(
        string $username = '',
        ?string $secret = null,
        ?string $password = null
    ) {
        $this->username = $username;
        $this->secret = $secret;
        $this->password = $password;
    }
}
