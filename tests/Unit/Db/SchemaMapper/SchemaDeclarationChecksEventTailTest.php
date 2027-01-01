<?php

/**
 * Tail test for SchemaDeclarationChecksEvent: without a stored-schema reader the check runs as a create.
 *
 * An event raised without a way to read the stored row answers no stored
 * schema, which is what a create checks against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SchemaDeclarationChecksEventTailTest extends TestCase {

	public function testWithoutAStoredSchemaReaderThereIsNoStoredSchema(): void {
		$this->assertNull((new SchemaDeclarationChecksEvent())->storedSchema());
	}

	public function testAReaderAnsweringTheStoredRowIsPassedOn(): void {
		$stored = new Schema();

		$this->assertSame($stored, (new SchemaDeclarationChecksEvent(storedSchema: static fn (): Schema => $stored))->storedSchema());
	}
}
