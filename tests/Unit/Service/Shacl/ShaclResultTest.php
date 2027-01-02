<?php

/**
 * ShaclResult: a validation result reads its shape id, severity and path off the compiled shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\Shacl\ShaclResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
#[CoversClass(ShaclResult::class)]
class ShaclResultTest extends TestCase
{
	/**
	 * A result carries the shape id, severity and path of its compiled shape.
	 *
	 * @return void
	 */
	public function testReadsShapeIdSeverityAndPath(): void
	{
		$path   = ['kind' => 'predicate', 'iri' => 'http://example.org/name'];
		$result = new ShaclResult(
			focusNode: ['type' => 'uri', 'value' => 'http://example.org/a'],
			component: 'http://www.w3.org/ns/shacl#MinCountConstraintComponent',
			shape: ['id' => 'http://example.org/Shape', 'targets' => ['severity' => 'http://www.w3.org/ns/shacl#Violation'], 'path' => $path],
			value: ['type' => 'literal', 'value' => 'x']
		);

		$this->assertSame('http://example.org/Shape', $result->shape);
		$this->assertSame('http://www.w3.org/ns/shacl#Violation', $result->severity);
		$this->assertSame($path, $result->path);
		$this->assertSame(['type' => 'literal', 'value' => 'x'], $result->value);
		$this->assertSame('http://www.w3.org/ns/shacl#MinCountConstraintComponent', $result->component);
	}//end testReadsShapeIdSeverityAndPath()

	/**
	 * A node shape has no path and a result may have no value.
	 *
	 * @return void
	 */
	public function testNodeShapeHasNoPathOrValue(): void
	{
		$result = new ShaclResult(
			focusNode: ['type' => 'bnode', 'value' => '_:b0'],
			component: 'c',
			shape: ['id' => '_:s', 'targets' => ['severity' => 's'], 'path' => null]
		);

		$this->assertNull($result->path);
		$this->assertNull($result->value);
	}//end testNodeShapeHasNoPathOrValue()
}//end class
