<?php

/**
 * Tail tests for ConnectionRegistryReader: rows found as entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use JsonSerializable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A found row that serialises is read as its serialised form.
 */
#[CoversClass(ConnectionRegistryReader::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class ConnectionRegistryReaderTailTest extends TestCase {

	/**
	 * An entity row is returned as the array it serialises to.
	 *
	 * @return void
	 */
	public function testAnEntityRowIsReadSerialised(): void {
		$register = new Register();
		$register->setSchemas([4]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlugInIds')->willReturn(new Schema());
		$row = new class () implements JsonSerializable {
			/**
			 * The row's data.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['status' => 'failed'];
			}
		};
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn([$row]);

		$reader = new ConnectionRegistryReader(registers: $registers, schemas: $schemas, objects: $objects);

		$this->assertSame([['status' => 'failed']], $reader->rows('synchronization_run', 10));
	}//end testAnEntityRowIsReadSerialised()
}//end class
