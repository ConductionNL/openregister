<?php

declare(strict_types=1);

/**
 * ObjectService lets an engine stamp the readOnly fields it names on one object, and nothing else.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Service\Object\WriteTarget;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * The readOnly rule of the update path inside a {@see ReadOnlyStamp}.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
 */
class ObjectServiceReadOnlyStampTest extends TestCase {

	/**
	 * A readOnly violation on the given property, as ValidateObject reports it.
	 *
	 * @param string $property The property.
	 *
	 * @return array<string, mixed>
	 */
	private static function violation(string $property): array {
		return ['property' => $property, 'attempted' => 'x', 'stored' => null, 'message' => $property . ' is readOnly'];
	}//end violation()

	/**
	 * An ObjectService whose update rules see a stored case and the given readOnly violations.
	 *
	 * @param array<int, array<string, mixed>> $readOnly What validateReadOnlyConstraints answers.
	 *
	 * @return ObjectService
	 */
	private function service(array $readOnly): ObjectService {
		$stored = new ObjectEntity();
		$stored->setObject(['title' => 'Case 1', 'mergeState' => null]);

		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('find')->willReturn($stored);

		$validate = $this->createMock(ValidateObject::class);
		$validate->method('validateReadOnlyConstraints')->willReturn($readOnly);
		$validate->method('validateImmutableConstraints')->willReturn([]);

		$reflection = new ReflectionClass(ObjectService::class);
		$service    = $reflection->newInstanceWithoutConstructor();
		foreach ([
			'objectMapper' => $mapper,
			'validateHandler' => $validate,
			'logger' => $this->createMock(LoggerInterface::class),
			'currentSchema' => new Schema(),
		] as $name => $value) {
			$reflection->getProperty(name: $name)->setValue(objectOrValue: $service, value: $value);
		}

		return $service;
	}//end service()

	/**
	 * Run the update path's readOnly / immutable rules on the given object.
	 *
	 * @param ObjectService $service The service.
	 * @param string        $uuid    The object being updated.
	 *
	 * @return void
	 */
	private function enforce(ObjectService $service, string $uuid='case-1'): void {
		$method = (new ReflectionClass(ObjectService::class))->getMethod(name: 'enforceReadOnlyOnUpdate');
		$method->invoke($service, ['title' => 'Case 1', 'mergeState' => 'merged-into-other'], new WriteTarget(uuid: $uuid));
	}//end enforce()

	/**
	 * Outside a stamp, a changed readOnly merge status is refused (no client can set it).
	 *
	 * @return void
	 */
	public function testAClientCannotStampTheField(): void {
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('mergeState');

		$this->enforce(service: $this->service(readOnly: [self::violation(property: 'mergeState')]));
	}//end testAClientCannotStampTheField()

	/**
	 * The engine stamps the field it names on the object it names, without a system scope.
	 *
	 * @return void
	 */
	public function testAnEngineStampsTheFieldItNames(): void {
		$service = $this->service(readOnly: [self::violation(property: 'mergeState')]);

		ReadOnlyStamp::run(
			uuid: 'case-1',
			properties: ['mergeState'],
			operation: fn () => $this->enforce(service: $service)
		);

		$this->assertFalse((new SystemOperationContext())->isActive());
		$this->assertFalse(ReadOnlyStamp::allows(uuid: 'case-1', property: 'mergeState'));
	}//end testAnEngineStampsTheFieldItNames()

	/**
	 * Another readOnly field in the same write is still refused.
	 *
	 * @return void
	 */
	public function testAnotherReadOnlyFieldInTheSameWriteIsStillRefused(): void {
		$service = $this->service(readOnly: [self::violation(property: 'mergeState'), self::violation(property: 'caseNumber')]);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('caseNumber');

		ReadOnlyStamp::run(
			uuid: 'case-1',
			properties: ['mergeState'],
			operation: fn () => $this->enforce(service: $service)
		);
	}//end testAnotherReadOnlyFieldInTheSameWriteIsStillRefused()

	/**
	 * A stamp on one object does not open the same field on another object.
	 *
	 * @return void
	 */
	public function testAStampOnOneObjectDoesNotOpenAnother(): void {
		$service = $this->service(readOnly: [self::violation(property: 'mergeState')]);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('mergeState');

		ReadOnlyStamp::run(
			uuid: 'case-1',
			properties: ['mergeState'],
			operation: fn () => $this->enforce(service: $service, uuid: 'case-2')
		);
	}//end testAStampOnOneObjectDoesNotOpenAnother()

	/**
	 * The scope ends with the callable, also when it throws, and nests.
	 *
	 * @return void
	 */
	public function testTheScopeEndsWithTheCallableAndNests(): void {
		try {
			ReadOnlyStamp::run(
				uuid: 'case-1',
				properties: ['mergeState'],
				operation: function (): void {
					ReadOnlyStamp::run(
						uuid: 'case-2',
						properties: ['goldenRecord', ''],
						operation: function (): void {
							$this->assertTrue(ReadOnlyStamp::allows(uuid: 'case-1', property: 'mergeState'));
							$this->assertTrue(ReadOnlyStamp::allows(uuid: 'case-2', property: 'goldenRecord'));
							$this->assertFalse(ReadOnlyStamp::allows(uuid: 'case-2', property: 'mergeState'));
							$this->assertFalse(ReadOnlyStamp::allows(uuid: 'case-2', property: ''));
						}
					);
					$this->assertFalse(ReadOnlyStamp::allows(uuid: 'case-2', property: 'goldenRecord'));
					throw new RuntimeException('boom');
				}
			);
		} catch (RuntimeException) {
			// Expected.
		}

		$this->assertFalse(ReadOnlyStamp::allows(uuid: 'case-1', property: 'mergeState'));
		$this->assertFalse(ReadOnlyStamp::allows(uuid: null, property: 'mergeState'));
	}//end testTheScopeEndsWithTheCallableAndNests()

	/**
	 * Instances and the class-name entry share one request-wide stack of stamps.
	 *
	 * @return void
	 */
	public function testInstancesAndTheClassNameEntryShareTheStamps(): void {
		$seen = (new ReadOnlyStamp(uuid: 'case-1', properties: ['mergeState']))->around(
			operation: fn (): array => [
				(new ReadOnlyStamp())->permits(uuid: 'case-1', property: 'mergeState'),
				ReadOnlyStamp::allows(uuid: 'case-1', property: 'mergeState'),
				ReadOnlyStamp::run(
					uuid: 'case-2',
					properties: ['goldenRecord'],
					operation: fn (): bool => (new ReadOnlyStamp())->permits(uuid: 'case-2', property: 'goldenRecord')
				),
			]
		);

		$this->assertSame([true, true, true], $seen);
		$this->assertFalse((new ReadOnlyStamp())->permits(uuid: 'case-1', property: 'mergeState'));
		$this->assertFalse((new ReadOnlyStamp())->permits(uuid: '', property: 'mergeState'));
	}//end testInstancesAndTheClassNameEntryShareTheStamps()
}//end class
