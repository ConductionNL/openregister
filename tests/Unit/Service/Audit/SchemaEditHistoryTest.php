<?php

/**
 * A schema's edits on the trail, handed out as plain values for the Kernel contract.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditPageRequest;
use OCA\OpenRegister\Db\AuditTrailPageQueryInterface;
use OCA\OpenRegister\Service\Audit\SchemaEditHistory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema edit history.
 */
#[CoversClass(\OCA\OpenRegister\Service\Audit\SchemaEditHistory::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditPageRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SchemaEditHistoryTest extends TestCase {

	/**
	 * The schema's `schema.updated` rows, newest first (the page query orders by id), become plain edits with their paths.
	 *
	 * @return void
	 */
	public function testRowsBecomePlainEditsWithTheirPaths(): void {
		$row = new AuditTrail();
		$row->setAction('schema.updated');
		$row->setUser('noor');
		$row->setUserName('Noor');
		$row->setCause('person');
		$row->setCreated(new DateTime('2026-12-02T09:30:00+00:00'));
		$row->setChanged(
			[
				'slug' => 'learner-profile',
				'fields' => [
					['path' => 'properties.level.title', 'old' => 'Level', 'new' => 'Niveau'],
					['path' => 'required', 'old' => ['level'], 'new' => []],
					'not an entry',
				],
			]
		);
		$bare = new AuditTrail();
		$bare->setChanged(['slug' => 'learner-profile']);

		$captured = null;
		$trail = $this->createMock(AuditTrailPageQueryInterface::class);
		$trail->method('page')->willReturnCallback(
			static function (AuditPageRequest $request) use ($row, $bare, &$captured): array {
				$captured = $request;
				return ['results' => [$row, $bare], 'nextCursor' => null];
			}
		);

		$edits = (new SchemaEditHistory(trail: $trail))->recentEdits(schemaId: 329, limit: 50);

		$this->assertSame(
			[
				['user' => 'noor', 'userName' => 'Noor', 'at' => '2026-12-02T09:30:00+00:00', 'cause' => 'person', 'paths' => ['properties.level.title', 'required']],
				['user' => '', 'userName' => '', 'at' => '', 'cause' => '', 'paths' => []],
			],
			$edits
		);
		$this->assertSame(['schema' => 329, 'action' => 'schema.updated'], $captured->criteria->filters);
		$this->assertSame(50, $captured->limit);
	}//end testRowsBecomePlainEditsWithTheirPaths()
}//end class
