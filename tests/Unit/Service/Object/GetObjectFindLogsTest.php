<?php

/**
 * An object's history is read by its uuid, the one identity that survives a move.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\GetObjectReadAudit;
use OCA\OpenRegister\Tests\Support\AuditTrailListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\GetObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GetObjectReadAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class GetObjectFindLogsTest extends TestCase {

	/**
	 * The route's register and schema, and the table's numeric id, do not narrow the history.
	 *
	 * @return void
	 */
	public function testHistoryIsReadByUuidOnly(): void {
		$this->assertSame(
			['action' => 'update', 'object_uuid' => 'u-1'],
			$this->filtersFor(filters: ['register' => '2', 'schema' => '20', 'object' => '9', 'action' => 'update'])
		);
	}//end testHistoryIsReadByUuidOnly()

	/**
	 * No filters still scopes the history to the object.
	 *
	 * @return void
	 */
	public function testHistoryWithoutFiltersIsStillThisObjectsOnly(): void {
		$this->assertSame(['object_uuid' => 'u-1'], $this->filtersFor(filters: []));
	}//end testHistoryWithoutFiltersIsStillThisObjectsOnly()

	/**
	 * The whole history is read, newest first, with no search term.
	 *
	 * @return void
	 */
	public function testHistoryIsTheWholePageNewestFirst(): void {
		$seen = null;
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('findTrail')->willReturnCallback(AuditTrailListing::positional(
			static function (?int $limit, ?int $offset, ?array $filters, ?array $sort, ?string $search) use (&$seen): array {
				$seen = [$limit, $offset, $sort, $search];
				return [];
			}
		));

		$handler = (new ReflectionClass(GetObject::class))->newInstanceWithoutConstructor();
		$property = (new ReflectionClass(GetObject::class))->getProperty('audit');
		$history = $this->createMock(ReadHistoryInterface::class);
		$property->setValue($handler, new GetObjectReadAudit($audit, $history));

		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$handler->findLogs(object: $object, filters: ['action' => 'update']);

		$this->assertSame([null, null, ['created' => 'DESC'], null], $seen);
	}//end testHistoryIsTheWholePageNewestFirst()

	/**
	 * The filters the mapper is asked with.
	 *
	 * @param array<string, mixed> $filters The filters of the request.
	 *
	 * @return array<string, mixed>
	 */
	private function filtersFor(array $filters): array {
		$seen = null;
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('findTrail')->willReturnCallback(AuditTrailListing::positional(
			static function (?int $limit, ?int $offset, array $asked) use (&$seen): array {
				$seen = $asked;
				return [];
			}
		));

		$handler = (new ReflectionClass(GetObject::class))->newInstanceWithoutConstructor();
		$property = (new ReflectionClass(GetObject::class))->getProperty('audit');
		$history = $this->createMock(ReadHistoryInterface::class);
		$property->setValue($handler, new GetObjectReadAudit($audit, $history));

		$object = new ObjectEntity();
		$object->setId(9);
		$object->setUuid('u-1');
		$handler->findLogs(object: $object, filters: $filters);

		return $seen;
	}//end filtersFor()
}//end class
