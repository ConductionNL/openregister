<?php

/**
 * AuditQueryService: entries without a creation date, and sorting on a field that is not supported.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\AuditQueryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Driven directly: these two units read only the rows they are given.
 */
#[CoversClass(\OCA\OpenRegister\Service\AuditQueryService::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
class AuditQueryServiceRowsTest extends TestCase {

	/**
	 * A row around one audit entry.
	 *
	 * @param string      $id      Its id, for telling rows apart.
	 * @param string|null $created When it was created.
	 *
	 * @return array{id: string, entity: AuditTrail}
	 */
	private static function row(string $id, ?string $created): array {
		$entry = new AuditTrail();
		if ($created !== null) {
			$entry->setCreated(new DateTime($created));
		}

		return ['id' => $id, 'entity' => $entry];
	}//end row()

	/**
	 * Call a private method on a service built without collaborators.
	 *
	 * @param string            $method    The method.
	 * @param array<int, mixed> $arguments The arguments.
	 *
	 * @return mixed The result.
	 */
	private function call(string $method, array $arguments): mixed {
		$service = (new ReflectionClass(AuditQueryService::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(AuditQueryService::class, $method))->invokeArgs($service, $arguments);
	}//end call()

	/**
	 * An entry with no creation date is outside every time window.
	 *
	 * @return void
	 */
	public function testAnUndatedEntryIsOutsideEveryWindow(): void {
		$this->assertFalse($this->call('isWithinBounds', [self::row('a', null), ['start' => null, 'end' => null]]));
		$this->assertTrue($this->call('isWithinBounds', [self::row('b', '2026-12-01'), ['start' => null, 'end' => null]]));
	}//end testAnUndatedEntryIsOutsideEveryWindow()

	/**
	 * Any sort field sorts by creation, ascending when asked; undated rows compare equal.
	 *
	 * @return void
	 */
	public function testAnyFieldSortsByCreation(): void {
		$rows = [self::row('late', '2026-12-03'), self::row('early', '2026-12-01'), self::row('mid', '2026-12-02')];

		$sorted = $this->call('sortRows', [$rows, ['sort' => 'action:asc']]);
		$this->assertSame(['early', 'mid', 'late'], array_column($sorted, 'id'));

		$undated = $this->call('sortRows', [[self::row('x', null), self::row('y', '2026-12-01')], ['sort' => 'created:desc']]);
		$this->assertSame(['x', 'y'], array_column($undated, 'id'));
	}//end testAnyFieldSortsByCreation()

	/**
	 * Without a sort filter the newest entry comes first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#scenario-admin-queries-ai-audit-entries-for-one-case
	 */
	public function testWithoutASortTheNewestEntryComesFirst(): void {
		$rows = [self::row('mid', '2026-12-02'), self::row('early', '2026-12-01'), self::row('late', '2026-12-03')];

		$sorted = $this->call('sortRows', [$rows, []]);
		$this->assertSame(['late', 'mid', 'early'], array_column($sorted, 'id'));
	}//end testWithoutASortTheNewestEntryComesFirst()
}//end class
