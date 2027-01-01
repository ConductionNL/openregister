<?php

/**
 * OpenRegister - excusing not-supplied properties from a schema object.
 *
 * Pins the two short paths of excuse(): nothing declared hands the schema
 * object back untouched, and a schema object without a required list comes
 * back as a copy that is not the original.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\NotSuppliedHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The short paths of NotSuppliedHandler::excuse().
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(NotSuppliedHandler::class)]
final class NotSuppliedHandlerTailTest extends TestCase {

	/**
	 * Nothing declared not supplied leaves the schema object as handed out.
	 *
	 * @return void
	 */
	public function testNothingDeclaredReturnsTheSameObject(): void {
		$schemaObject = new stdClass();
		$schemaObject->required = ['bsn'];

		$this->assertSame($schemaObject, (new NotSuppliedHandler())->excuse(schemaObject: $schemaObject, declared: []));
	}//end testNothingDeclaredReturnsTheSameObject()

	/**
	 * Without a required list the copy comes back as is, the original untouched.
	 *
	 * @return void
	 */
	public function testNoRequiredListReturnsAnUnchangedCopy(): void {
		$schemaObject = new stdClass();
		$schemaObject->type = 'object';
		$schemaObject->required = 'bsn';

		$excused = (new NotSuppliedHandler())->excuse(schemaObject: $schemaObject, declared: ['bsn' => 'onbekend']);

		$this->assertNotSame($schemaObject, $excused);
		$this->assertSame('object', $excused->type);
		$this->assertSame('bsn', $excused->required);
	}//end testNoRequiredListReturnsAnUnchangedCopy()
}//end class
