<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ReferencingSchema;
use PHPUnit\Framework\TestCase;

/**
 * A referencing schema moved to another register keeps its schema and fields.
 *
 * @covers \OCA\OpenRegister\Service\Archival\ReferencingSchema
 */
final class ReferencingSchemaTest extends TestCase {

	public function testInRegisterChangesOnlyTheRegister(): void {
		$schema   = new Schema();
		$template = new ReferencingSchema(registerId: 0, schema: $schema, fieldName: 'zaak', additionalFieldNames: ['hoofdzaak']);
		$placed   = $template->inRegister(registerId: 7);
		$this->assertSame(7, $placed->registerId);
		$this->assertSame($schema, $placed->schema);
		$this->assertSame('zaak', $placed->fieldName);
		$this->assertSame(['hoofdzaak'], $placed->additionalFieldNames);
		$this->assertSame(0, $template->registerId, 'the template is left as it was');
	}
}
