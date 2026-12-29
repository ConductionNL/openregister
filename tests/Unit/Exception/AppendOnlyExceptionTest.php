<?php

/**
 * AppendOnlyExceptionTest
 *
 * The 405 an append-only schema answers: its body, code, default operation and getters.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#toresponsebody-envelope-shape
 * @spec openspec/specs/audit-trail-immutable/spec.md#http-code-and-default-operation
 * @spec openspec/specs/audit-trail-immutable/spec.md#getters-expose-constructor-args
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\AppendOnlyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\AppendOnlyException::class)]
final class AppendOnlyExceptionTest extends TestCase {

	/**
	 * The body carries exactly error, message, schema and operation.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#toresponsebody-envelope-shape
	 *
	 * @return void
	 */
	public function testTheResponseBodyHasExactlyItsFourKeys(): void {
		$exception = new AppendOnlyException(schemaIdentifier: 'xapi-statements', operation: 'delete');

		$this->assertSame(
			[
				'error' => 'SCHEMA_APPEND_ONLY',
				'message' => 'SCHEMA_APPEND_ONLY: Schema "xapi-statements" is append-only; delete operations are not permitted.',
				'schema' => 'xapi-statements',
				'operation' => 'delete',
			],
			$exception->toResponseBody()
		);
	}//end testTheResponseBodyHasExactlyItsFourKeys()

	/**
	 * Given only a schema, the code is 405 and the operation is update.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#http-code-and-default-operation
	 *
	 * @return void
	 */
	public function testTheCodeIs405AndTheOperationDefaultsToUpdate(): void {
		$exception = new AppendOnlyException(schemaIdentifier: 'attestations');

		$this->assertSame(405, $exception->getCode());
		$this->assertSame('update', $exception->getOperation());
		$this->assertSame(
			'SCHEMA_APPEND_ONLY: Schema "attestations" is append-only; update operations are not permitted.',
			$exception->getMessage()
		);
	}//end testTheCodeIs405AndTheOperationDefaultsToUpdate()

	/**
	 * The getters return what the constructor was given.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#getters-expose-constructor-args
	 *
	 * @return void
	 */
	public function testTheGettersReturnTheConstructorArguments(): void {
		$exception = new AppendOnlyException(schemaIdentifier: 'attestations', operation: 'update');

		$this->assertSame('attestations', $exception->getSchemaIdentifier());
		$this->assertSame('update', $exception->getOperation());
	}//end testTheGettersReturnTheConstructorArguments()
}//end class
