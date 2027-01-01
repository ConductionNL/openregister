<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ReferencingSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A referencing schema moved to another register keeps its schema and fields.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\ReferencingSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ReferencingSchemaTest extends TestCase {

	public function testInRegisterChangesOnlyTheRegister(): void {
		$schema   = new Schema();
		$template = new ReferencingSchema(registerId: 0, schema: $schema, fieldName: 'zaak', additionalFieldNames: ['hoofdzaak']);
		$placed   = $template->inRegister(registerId: 7);
		$this->assertSame(expected: 7, actual: $placed->registerId);
		$this->assertSame(expected: $schema, actual: $placed->schema);
		$this->assertSame(expected: 'zaak', actual: $placed->fieldName);
		$this->assertSame(expected: ['hoofdzaak'], actual: $placed->additionalFieldNames);
		$this->assertSame(expected: 0, actual: $template->registerId, message: 'the template is left as it was');
	}
}
