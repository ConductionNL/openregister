<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenedSecretMemo through SecretAtRest: an opened secret is decrypted once
 * per sealed value, an unreadable one is never remembered, and two instances
 * never share an entry.
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Support;

use OCA\OpenRegister\Db\Support\OpenedSecretMemo;
use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCP\IConfig;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class OpenedSecretMemoTest extends TestCase
{
    private int $decrypts = 0;

    protected function setUp(): void
    {
        if (function_exists('apcu_enabled') === false || apcu_enabled() === false) {
            $this->markTestSkipped('APCu is not enabled for the CLI.');
        }
    }

    private function memo(string $instance): OpenedSecretMemo
    {
        $config = $this->createStub(IConfig::class);
        $config->method('getSystemValueString')->willReturn($instance);
        return new OpenedSecretMemo($config);
    }

    private function secrets(string $instance, bool $broken = false): SecretAtRest
    {
        $crypto = $this->createStub(ICrypto::class);
        $crypto->method('decrypt')->willReturnCallback(function (string $cipher) use ($broken): string {
            $this->decrypts++;
            if ($broken === true) {
                throw new RuntimeException('HMAC does not match');
            }
            return 'plain-' . $cipher;
        });

        return new SecretAtRest($crypto, null, $this->memo($instance));
    }

    public function testASealedValueIsDecryptedOnce(): void
    {
        $sealed = SecretAtRest::PREFIX . bin2hex(random_bytes(8));

        $first  = $this->secrets('inst-a')->open($sealed);
        $second = $this->secrets('inst-a')->open($sealed);

        $this->assertSame($first, $second);
        $this->assertSame('plain-' . substr($sealed, strlen(SecretAtRest::PREFIX)), $second);
        $this->assertSame(1, $this->decrypts);
    }

    public function testAnotherInstanceDoesNotSeeTheEntry(): void
    {
        $sealed = SecretAtRest::PREFIX . bin2hex(random_bytes(8));

        $this->secrets('inst-a')->open($sealed);
        $this->secrets('inst-b')->open($sealed);

        $this->assertSame(2, $this->decrypts);
    }

    public function testAnUnreadableValueIsNeverRemembered(): void
    {
        $sealed = SecretAtRest::PREFIX . bin2hex(random_bytes(8));

        $this->assertNull($this->secrets('inst-a', broken: true)->open($sealed));
        $this->assertNull($this->memo('inst-a')->get($sealed));
        $this->assertNull($this->secrets('inst-a', broken: true)->open($sealed));
        $this->assertSame(2, $this->decrypts);
    }

    public function testAPlainValueIsNotRemembered(): void
    {
        $this->assertSame('as-is', $this->secrets('inst-a')->open('as-is'));
        $this->assertNull($this->memo('inst-a')->get('as-is'));
        $this->assertSame(0, $this->decrypts);
    }

    public function testWithoutApcuNothingIsRemembered(): void
    {
        $sealed = SecretAtRest::PREFIX . bin2hex(random_bytes(8));
        $this->secrets('inst-a')->open($sealed);

        \OCA\OpenRegister\Tests\Support\FunctionShadow::override('apcu_enabled', static fn (array $args, callable $real): bool => false);
        try {
            $this->assertNull($this->memo('inst-a')->get($sealed));
            $this->secrets('inst-a')->open($sealed);
        } finally {
            \OCA\OpenRegister\Tests\Support\FunctionShadow::reset();
        }

        $this->assertSame(2, $this->decrypts);
    }
}
