<?php

/**
 * Unit tests for the FieldTypes tables the entities register their columns from.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\Application\ApplicationFieldTypes;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJob\BulkJobFieldTypes;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItem\CaseItemFieldTypes;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRun\ExportRunFieldTypes;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowFieldTypes;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerFieldTypes;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersion\FlowVersionFieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApplicationFieldTypes::class)]
#[CoversClass(BulkJobFieldTypes::class)]
#[CoversClass(CaseItemFieldTypes::class)]
#[CoversClass(ExportRunFieldTypes::class)]
#[CoversClass(FlowFieldTypes::class)]
#[CoversClass(FlowTimerFieldTypes::class)]
#[CoversClass(FlowVersionFieldTypes::class)]
#[UsesClass(Application::class)]
#[UsesClass(BulkJob::class)]
#[UsesClass(CaseItem::class)]
#[UsesClass(ExportRun::class)]
#[UsesClass(Flow::class)]
#[UsesClass(FlowTimer::class)]
#[UsesClass(FlowVersion::class)]
final class EntityFieldTypeRegistrationTest extends TestCase {

	private const NEXTCLOUD_TYPES = ['string', 'integer', 'int', 'boolean', 'bool', 'float', 'double', 'json', 'blob', 'datetime', 'date', 'time'];

	/**
	 * @return array<string, array{0: class-string, 1: array<string, string>}>
	 */
	public static function entities(): array {
		return [
			'application' => [Application::class, ApplicationFieldTypes::types()],
			'bulk job' => [BulkJob::class, BulkJobFieldTypes::types()],
			'case item' => [CaseItem::class, CaseItemFieldTypes::types()],
			'export run' => [ExportRun::class, ExportRunFieldTypes::types()],
			'flow' => [Flow::class, FlowFieldTypes::types()],
			'flow timer' => [FlowTimer::class, FlowTimerFieldTypes::types()],
			'flow version' => [FlowVersion::class, FlowVersionFieldTypes::types()],
		];
	}

	/**
	 * Columns whose type matters to a reader: counters, booleans, floats and dates, pinned as literals.
	 *
	 * @return array<string, array{0: class-string, 1: array<string, string>}>
	 */
	public static function pinned(): array {
		return [
			'application' => [Application::class, ['storageQuota' => 'integer', 'active' => 'boolean', 'configurations' => 'json', 'created' => 'datetime']],
			'bulk job' => [BulkJob::class, ['total' => 'integer', 'report' => 'json', 'reversibleUntil' => 'datetime', 'cursor' => 'integer']],
			'case item' => [CaseItem::class, ['registerId' => 'integer', 'isTerminal' => 'boolean', 'entryCriteria' => 'json', 'dueAt' => 'datetime', 'realisationCount' => 'integer']],
			'export run' => [ExportRun::class, ['rowCount' => 'integer', 'downloadCount' => 'integer', 'producedAt' => 'datetime', 'status' => 'string']],
			'flow' => [Flow::class, ['enabled' => 'boolean', 'version' => 'integer', 'nodes' => 'json', 'lastRunAt' => 'datetime']],
			'flow timer' => [FlowTimer::class, ['budgetValue' => 'float', 'breached' => 'boolean', 'fireAt' => 'datetime', 'escalationRules' => 'json']],
			'flow version' => [FlowVersion::class, ['version' => 'integer', 'publishedAt' => 'datetime', 'definitionHash' => 'string']],
		];
	}

	#[DataProvider('entities')]
	public function testTheEntityRegistersEveryColumnOfTheTableAndTheId(string $entity, array $types): void {
		$registered = (new $entity())->getFieldTypes();

		$this->assertSame('integer', $registered['id']);
		unset($registered['id']);
		$this->assertSame($types, $registered);
	}

	#[DataProvider('pinned')]
	public function testTheColumnsThatMatterHaveTheTypeTheDatabaseNeeds(string $entity, array $expected): void {
		$registered = (new $entity())->getFieldTypes();

		foreach ($expected as $field => $type) {
			$this->assertSame($type, $registered[$field], $entity . '.' . $field);
		}
	}

	#[DataProvider('entities')]
	public function testEveryTypeIsOneNextcloudCanCast(string $entity, array $types): void {
		$this->assertNotSame([], $types);
		foreach ($types as $field => $type) {
			$this->assertContains($type, self::NEXTCLOUD_TYPES, $entity . '.' . $field);
		}
	}

	public function testADatetimeColumnCastsAStringIntoADateTime(): void {
		$run = new ExportRun();
		$run->setProducedAt('2026-12-21 06:00:00');

		$this->assertInstanceOf(\DateTime::class, $run->getProducedAt());
		$this->assertSame('2026-12-21', $run->getProducedAt()->format('Y-m-d'));
	}

	public function testTheFlowVersionJsonOrderNamesOnlyRegisteredColumns(): void {
		foreach (FlowVersionFieldTypes::JSON_ORDER as $field) {
			$this->assertArrayHasKey($field, FlowVersionFieldTypes::types());
		}
	}
}
