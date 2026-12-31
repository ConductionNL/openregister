<?php

/**
 * Unit test for CircularReferenceException.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\CircularReferenceException;
use OCA\OpenRegister\Exception\ReferenceCycle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\CircularReferenceException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReferenceCycle::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
class CircularReferenceExceptionTest extends TestCase {

	public function testItNamesTheObjectAndSchemaAndCarriesTheCycle(): void {
		$error = new CircularReferenceException(
			referenceCycle: new ReferenceCycle(referencedUuid: 'a', targetSchemaSlug: 'node', cycle: ['a', 'b', 'a'])
		);

		$this->assertSame(expected: "Circular reference detected for object 'a' in schema 'node'", actual: $error->getMessage());
		$this->assertSame(expected: 422, actual: $error->getCode());
		$this->assertSame(expected: 'a', actual: $error->getReferencedUuid());
		$this->assertSame(expected: 'node', actual: $error->getTargetSchemaSlug());
		$this->assertSame(expected: ['a', 'b', 'a'], actual: $error->getCycle());
	}

	public function testToArrayCarriesTheCycleTheMessageAndTheCode(): void {
		$error = new CircularReferenceException(referenceCycle: new ReferenceCycle(referencedUuid: 'x', targetSchemaSlug: 'part'), code: 400);

		$this->assertSame(
			expected: [
				'referencedUuid'   => 'x',
				'targetSchemaSlug' => 'part',
				'cycle'            => [],
				'message'          => "Circular reference detected for object 'x' in schema 'part'",
				'code'             => 400,
			],
			actual: $error->toArray()
		);
	}
}//end class
