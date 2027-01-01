<?php

/**
 * The toArray() shape and default messages of the reference-existence exceptions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\CircularReferenceException;
use OCA\OpenRegister\Exception\ReferenceCycle;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use PHPUnit\Framework\TestCase;

/**
 * A broken or circular reference answers with a fixed diagnostic array and a message built from its fields.
 */
class ReferenceExceptionsShapeTest extends TestCase {
	/**
	 * A broken reference exposes exactly its four fields plus message and code 422.
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md#scenario-referencevalidationexception-toarray-shape
	 *
	 * @return void
	 */
	public function testReferenceValidationExceptionToArrayShape(): void {
		$exception = new ReferenceValidationException(
			reference: new BrokenReference(
				propertyName: 'assignee',
				referencedUuid: 'nonexistent-uuid',
				targetSchemaSlug: 'person',
				targetRegister: 'procest'
			)
		);

		$this->assertSame(
			[
				'propertyName' => 'assignee',
				'referencedUuid' => 'nonexistent-uuid',
				'targetSchemaSlug' => 'person',
				'targetRegister' => 'procest',
				'message' => "Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'",
				'code' => 422,
			],
			$exception->toArray()
		);
		$this->assertSame('assignee', $exception->getPropertyName());
		$this->assertSame('nonexistent-uuid', $exception->getReferencedUuid());
		$this->assertSame('person', $exception->getTargetSchemaSlug());
		$this->assertSame('procest', $exception->getTargetRegister());

	}//end testReferenceValidationExceptionToArrayShape()

	/**
	 * A circular reference exposes its uuid, schema and the visited chain, plus message and code 422.
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md#scenario-circularreferenceexception-toarray-shape
	 *
	 * @return void
	 */
	public function testCircularReferenceExceptionToArrayShape(): void {
		$cycle = [
			['register' => 'incidents', 'schema' => 'incident', 'uuid' => 'obj-a'],
			['register' => 'incidents', 'schema' => 'incident', 'uuid' => 'obj-b'],
			['register' => 'incidents', 'schema' => 'incident', 'uuid' => 'obj-a'],
		];

		$exception = new CircularReferenceException(
			new ReferenceCycle(referencedUuid: 'obj-a', targetSchemaSlug: 'incident', cycle: $cycle)
		);

		$this->assertSame(
			[
				'referencedUuid' => 'obj-a',
				'targetSchemaSlug' => 'incident',
				'cycle' => $cycle,
				'message' => "Circular reference detected for object 'obj-a' in schema 'incident'",
				'code' => 422,
			],
			$exception->toArray()
		);
		$this->assertSame('obj-a', $exception->getReferencedUuid());
		$this->assertSame('incident', $exception->getTargetSchemaSlug());
		$this->assertSame($cycle, $exception->getCycle());

	}//end testCircularReferenceExceptionToArrayShape()

	/**
	 * Without a message argument the circular-reference message is built from the uuid and schema.
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md#scenario-default-message-built-from-fields
	 *
	 * @return void
	 */
	public function testCircularReferenceDefaultMessageIsBuiltFromFields(): void {
		$exception = new CircularReferenceException(
			new ReferenceCycle(referencedUuid: 'case-42', targetSchemaSlug: 'zaak')
		);

		$this->assertSame(
			"Circular reference detected for object 'case-42' in schema 'zaak'",
			$exception->getMessage()
		);

	}//end testCircularReferenceDefaultMessageIsBuiltFromFields()
}//end class
