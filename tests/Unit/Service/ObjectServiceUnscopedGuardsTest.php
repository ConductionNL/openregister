<?php

/**
 * ObjectService guards that hold before any schema is set, and the system-operation scope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectReadChecks;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectFindRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ObjectReadChecks::class)]
final class ObjectServiceUnscopedGuardsTest extends TestCase {

	/**
	 * An ObjectService with no register or schema set and no collaborators.
	 *
	 * @return ObjectService
	 */
	private function service(): ObjectService {
		return (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
	}//end service()

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		return (new ReflectionMethod(ObjectService::class, $method))->invokeArgs($this->service(), $args);
	}//end call()

	/**
	 * runAsSystem() runs the operation inside a system-operation scope and returns its result.
	 *
	 * @return void
	 */
	public function testRunAsSystemScopesTheOperation(): void {
		$this->assertFalse((new SystemOperationContext())->isActive());

		$result = $this->service()->runAsSystem(static fn (): array => ['active' => (new SystemOperationContext())->isActive()]);

		$this->assertSame(['active' => true], $result);
		$this->assertFalse((new SystemOperationContext())->isActive());
	}//end testRunAsSystemScopesTheOperation()

	/**
	 * Rendering a found object without a schema is refused.
	 *
	 * @return void
	 */
	public function testRenderingWithoutASchemaIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Schema must be set before rendering entity.');
		$this->call(
			'renderFoundObject',
			[new ObjectEntity(), new ObjectFindRequest(id: 'u-1', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false))]
		);
	}//end testRenderingWithoutASchemaIsRefused()

	/**
	 * Preparing a save without a resolved schema is a validation error, not a type error.
	 *
	 * @return void
	 */
	public function testPreparingASaveWithoutASchemaIsAValidationError(): void {
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Schema could not be resolved for this object; provide a valid register/schema.');
		$this->call('prepareObjectForSave', [['title' => 'x'], ['uuid' => null, 'isCreate' => true]]);
	}//end testPreparingASaveWithoutASchemaIsAValidationError()

	/**
	 * Without a schema there are no lens properties to refuse.
	 *
	 * @return void
	 */
	public function testLensCheckWithoutASchemaIsANoOp(): void {
		$this->assertNull($this->call('enforceLensesAreReadOnly', [['anything' => 1]]));
	}//end testLensCheckWithoutASchemaIsANoOp()
}//end class
