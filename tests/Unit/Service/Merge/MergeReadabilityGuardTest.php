<?php

/**
 * MergeReadabilityGuard and MergeUnreadableProperties refuse a merge the caller cannot fully read.
 *
 * A schema without property-level authorization is not checked at all. With
 * it, every property of either object the caller may not read is listed once,
 * sorted; the attempt is audited on both objects and the merge is refused with
 * those properties. An object that cannot be read unrendered contributes
 * nothing and is logged.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReadabilityGuard;
use OCA\OpenRegister\Service\Merge\MergeUnreadableProperties;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SchemaProperty;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeReadabilityGuardTest extends TestCase {

	private array $audited = [];

	private array $warnings = [];

	private function object(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end object()

	private function schema(bool $guarded): Schema {
		$properties = ['name' => ['type' => 'string']];
		if ($guarded === true) {
			$properties['medicalNote'] = ['type' => 'string', 'authorization' => ['read' => ['care-team']]];
		}

		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	private function guard(array $byId, array $unreadable): MergeReadabilityGuard {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static function ($id) use ($byId) {
				$answer = ($byId[(string)$id] ?? null);
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturnCallback(
			static fn (SchemaProperty $property): bool => in_array($property->name, $unreadable, true) === false
		);
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('recordObjectEvent')->willReturnCallback(
			function ($event): void {
				$this->audited[] = $event;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		return new MergeReadabilityGuard(new MergeUnreadableProperties($objectService, $rbac, $logger), $audit, $logger);
	}//end guard()

	public function testASchemaWithoutPropertyAuthorizationIsNotChecked(): void {
		$from = $this->object('from-uuid', ['name' => 'A']);
		$into = $this->object('into-uuid', ['name' => 'B']);

		$this->guard([], ['name'])->guardFullyReadable(new MergePair($from, $into, $this->schema(false), []));

		$this->assertSame([], $this->audited);
	}//end testASchemaWithoutPropertyAuthorizationIsNotChecked()

	public function testAnUnreadablePropertyIsAuditedOnBothObjectsAndRefused(): void {
		$from = $this->object('from-uuid', ['name' => 'A', 'medicalNote' => 'x']);
		$into = $this->object('into-uuid', ['name' => 'B', 'medicalNote' => 'y', 'allergy' => 'z']);
		$guard = $this->guard(['from-uuid' => $from, 'into-uuid' => $into], ['medicalNote', 'allergy']);

		try {
			$guard->guardFullyReadable(new MergePair($from, $into, $this->schema(true), []));
			$this->fail('A merge with an unreadable property must be refused.');
		} catch (MergeNotFullyReadableException $e) {
			$this->assertSame(['allergy', 'medicalNote'], $e->getProperties());
		}

		$this->assertCount(2, $this->audited);
	}//end testAnUnreadablePropertyIsAuditedOnBothObjectsAndRefused()

	public function testAnObjectThatCannotBeReadUnrenderedContributesNothing(): void {
		$from = $this->object('from-uuid', ['name' => 'A', 'medicalNote' => 'x']);
		$into = $this->object('into-uuid', ['name' => 'B']);
		$guard = $this->guard(['from-uuid' => new RuntimeException('read down'), 'into-uuid' => $into], ['medicalNote']);

		$guard->guardFullyReadable(new MergePair($from, $into, $this->schema(true), []));

		$this->assertSame([], $this->audited);
		$this->assertSame(['[MergeService] unrendered read failed: read down'], $this->warnings);
	}//end testAnObjectThatCannotBeReadUnrenderedContributesNothing()
}//end class
