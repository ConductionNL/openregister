<?php

/**
 * Provider rows are heard from the owning app only, and never grant a
 * reserved group.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\MatrixRowsRequestedEvent;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use OCA\OpenRegister\Service\Rbac\MatrixRowsFromApps;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\MatrixRowsFromApps::class)]
#[CoversClass(\OCA\OpenRegister\Event\MatrixRowsRequestedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowWhere::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\DeclaredActions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AppRowsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowFindings::class)]
class MatrixRowsFromAppsTest extends TestCase {

	private const MATRIX = ['field' => 'assignedGroup', 'rowsFrom' => 'dossiq.case-type-rights'];

	/**
	 * A case schema keyed on its assigned group.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(71);
		$schema->setProperties(['assignedGroup' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	/**
	 * The rows that reach the compiler when the listener answers as given.
	 *
	 * @param callable             $listener The listener.
	 * @param LoggerInterface|null $logger   The logger.
	 *
	 * @return array<int, array<string, mixed>> The matrix rows.
	 */
	private function rows(callable $listener, ?LoggerInterface $logger = null): array {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($listener): void {
				if ($event instanceof MatrixRowsRequestedEvent) {
					$listener($event);
				}
			}
		);

		$apps = new MatrixRowsFromApps(
			$dispatcher,
			new DepartmentMatrixValidator(),
			($logger ?? $this->createMock(LoggerInterface::class))
		);

		return $apps->withAppRows(schema: $this->schema(), matrix: self::MATRIX)['rows'];
	}//end rows()

	/**
	 * The control: the owning app's row for an ordinary group is kept.
	 *
	 * @return void
	 */
	public function testTheOwningAppsRowIsKept(): void {
		$rows = $this->rows(
			listener: static fn (MatrixRowsRequestedEvent $event) => $event->addRows(
				rows: [['value' => 'team-a', 'group' => 'inspectors', 'actions' => ['read']]],
				appId: 'dossiq'
			)
		);

		$this->assertCount(1, $rows);
		$this->assertSame('inspectors', $rows[0]['group']);
	}//end testTheOwningAppsRowIsKept()

	/**
	 * A provider row granting `public` (or `authenticated`, `admin`) is dropped with a warning.
	 *
	 * @return void
	 */
	public function testAPublicRowIsDroppedWithAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$warnings = 0;
		$logger->method('warning')->willReturnCallback(
			static function () use (&$warnings): void {
				$warnings++;
			}
		);

		$rows = $this->rows(
			listener: static fn (MatrixRowsRequestedEvent $event) => $event->addRows(
				rows: [
					['value' => 'team-a', 'group' => 'public', 'actions' => ['read']],
					['value' => 'team-a', 'group' => 'Authenticated', 'actions' => ['read', 'readFiles']],
					['value' => 'team-a', 'group' => 'admin', 'actions' => ['read']],
				],
				appId: 'dossiq'
			),
			logger: $logger
		);

		$this->assertSame([], $rows);
		$this->assertSame(3, $warnings);
	}//end testAPublicRowIsDroppedWithAWarning()

	/**
	 * Another app answering the provider, or an app that names none, is not heard.
	 *
	 * @return void
	 */
	public function testRowsFromAnotherAppOrNoAppAreDropped(): void {
		$rows = $this->rows(
			listener: static function (MatrixRowsRequestedEvent $event): void {
				$event->addRows(rows: [['value' => 'team-a', 'group' => 'inspectors', 'actions' => ['read']]], appId: 'otherapp');
				$event->addRows(rows: [['value' => 'team-b', 'group' => 'inspectors', 'actions' => ['read']]]);
			}
		);

		$this->assertSame([], $rows);
	}//end testRowsFromAnotherAppOrNoAppAreDropped()

	/**
	 * A non-boolean `fileVerbs` is refused at save time.
	 *
	 * @return void
	 */
	public function testANonBooleanFileVerbsIsRefused(): void {
		$validator = new DepartmentMatrixValidator();
		$properties = ['assignedGroup' => ['type' => 'string']];
		$matrix = ['field' => 'assignedGroup', 'userSource' => ['groups' => true], 'rowsFrom' => 'dossiq.case-type-rights'];

		$refused = $validator->validate(properties: $properties, authorization: ['matrix' => $matrix + ['fileVerbs' => 'true']]);
		$kept    = $validator->validate(properties: $properties, authorization: ['matrix' => $matrix + ['fileVerbs' => false]]);

		$this->assertContains('matrix.bad-file-verbs', array_column($refused, 'code'));
		$this->assertSame([], $kept);
	}//end testANonBooleanFileVerbsIsRefused()
}//end class
