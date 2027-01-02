<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of MagicFlaggedEncryption::forObject and ::forRows, which no
 * test called: a schema without encrypted properties passes data through and
 * never asks for the handler; with one, a missing handler refuses to store in
 * the clear; rows wrapped under `object` are encrypted inside the wrapper and
 * non-array rows are left alone.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicFlaggedEncryption;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldEncryptionHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class MagicFlaggedEncryptionDirectTest extends TestCase
{
    private function schema(bool $encrypted): Schema
    {
        $schema = new Schema();
        $schema->setSlug('dossier');
        $schema->setProperties(['bsn' => ['type' => 'string', 'x-openregister-encrypted' => $encrypted]]);
        return $schema;
    }

    private function handler(): FieldEncryptionHandlerInterface
    {
        $handler = $this->createStub(FieldEncryptionHandlerInterface::class);
        $handler->method('encryptProperties')->willReturnCallback(
            static function (array $data): array {
                foreach ($data as $key => $value) {
                    $data[$key] = 'enc:' . $value;
                }

                return $data;
            }
        );
        return $handler;
    }

    public function testPlainSchemaPassesThroughWithoutAHandler(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->never())->method('get');
        $encryption = new MagicFlaggedEncryption($container);

        $this->assertSame(['bsn' => '1'], $encryption->forObject(['bsn' => '1'], $this->schema(false)));
        $this->assertSame([['bsn' => '1'], 'x'], $encryption->forRows([['bsn' => '1'], 'x'], $this->schema(false)));
    }

    public function testEncryptedSchemaWithoutHandlerRefuses(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Schema "dossier" has encrypted properties');
        (new MagicFlaggedEncryption($container))->forObject(['bsn' => '1'], $this->schema(true));
    }

    public function testRowsAreEncryptedInsideTheirWrapper(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn($this->handler());
        $encryption = new MagicFlaggedEncryption($container);

        $this->assertSame(['bsn' => 'enc:1'], $encryption->forObject(['bsn' => '1'], $this->schema(true)));
        $this->assertSame(
            ['a' => ['object' => ['bsn' => 'enc:2'], 'uuid' => 'u'], 'b' => ['bsn' => 'enc:3'], 'c' => 7],
            $encryption->forRows(['a' => ['object' => ['bsn' => '2'], 'uuid' => 'u'], 'b' => ['bsn' => '3'], 'c' => 7], $this->schema(true))
        );
    }
}
