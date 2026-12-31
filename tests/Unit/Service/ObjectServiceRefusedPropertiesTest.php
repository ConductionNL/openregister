<?php

/**
 * ObjectService refuses a write naming lens properties, and words its refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hinge\LensResolver::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ObjectServiceRefusedPropertiesTest extends TestCase {

	/**
	 * The logger the service under test writes to.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * An ObjectService with only a logger and, optionally, a current schema.
	 *
	 * @param Schema|null $schema The current schema.
	 *
	 * @return ObjectService
	 */
	private function service(?Schema $schema=null): ObjectService {
		$service      = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		(new ReflectionProperty(ObjectService::class, 'logger'))->setValue($service, $this->logger);
		(new ReflectionProperty(ObjectService::class, 'currentSchema'))->setValue($service, $schema);

		return $service;
	}//end service()

	/**
	 * A schema declaring the given lens properties.
	 *
	 * @param array<int,string> $names The lens property names.
	 *
	 * @return Schema
	 */
	private function schemaWithLenses(array $names): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setConfiguration(
			[Schema::LENS_ANNOTATION => array_fill_keys($names, ['through' => 'owner', 'property' => 'name'])]
		);

		return $schema;
	}//end schemaWithLenses()

	/**
	 * Invoke a private method.
	 *
	 * @param ObjectService $service The service
	 * @param string        $method  The method
	 * @param array         $args    The arguments
	 *
	 * @return mixed
	 */
	private function call(ObjectService $service, string $method, array $args): mixed {
		return (new ReflectionMethod(ObjectService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * One refused property reads "property", several read "properties".
	 *
	 * @return void
	 */
	public function testTheRefusalNamesOneOrSeveralProperties(): void {
		$service = $this->service();

		$this->assertSame(
			expected: 'Cannot write lens property: a',
			actual: $this->call(service: $service, method: 'describeRefusedProperties', args: [['a'], 'write lens'])
		);
		$this->assertSame(
			expected: 'Cannot change immutable properties: a, b',
			actual: $this->call(service: $service, method: 'describeViolations', args: [[['property' => 'a'], ['property' => 'b']], 'change immutable'])
		);
	}//end testTheRefusalNamesOneOrSeveralProperties()

	/**
	 * A payload naming lens properties is refused, the refusal names them and the refusal is logged.
	 *
	 * @return void
	 */
	public function testAWriteNamingLensPropertiesIsRefusedAndLogged(): void {
		$service = $this->service(schema: $this->schemaWithLenses(names: ['ownerName', 'ownerCity']));
		$this->logger->expects($this->once())->method('info')->with(
			'[ObjectService] lens write refused',
			$this->callback(callback: static fn (array $context): bool => $context['schemaId'] === 7 && $context['properties'] === ['ownerName', 'ownerCity'])
		);

		$this->expectException(exception: ValidationException::class);
		$this->expectExceptionMessage(
			message: 'Cannot write lens properties: ownerName, ownerCity. A lens reads a referenced record and is never stored.'
		);
		$this->call(service: $service, method: 'enforceLensesAreReadOnly', args: [['ownerName' => 'x', 'ownerCity' => 'y', 'title' => 't']]);
	}//end testAWriteNamingLensPropertiesIsRefusedAndLogged()

	/**
	 * A payload naming no lens property passes and logs nothing.
	 *
	 * @return void
	 */
	public function testAWriteWithoutLensPropertiesPasses(): void {
		$service = $this->service(schema: $this->schemaWithLenses(names: ['ownerName']));
		$this->logger->expects($this->never())->method('info');

		$this->assertNull(actual: $this->call(service: $service, method: 'enforceLensesAreReadOnly', args: [['title' => 't']]));
	}//end testAWriteWithoutLensPropertiesPasses()
}//end class
