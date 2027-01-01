<?php

/**
 * Unit tests for ReportResultStore.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportResultStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A template with a `result` block stores each run's figures as an object.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
#[CoversClass(ReportResultStore::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ObjectEntity::class)]
final class ReportResultStoreTest extends TestCase {

	/**
	 * What saveObject received.
	 *
	 * @var list<array{0: array<string, mixed>, 1: ObjectSaveOptions}>
	 */
	private array $saved = [];

	/**
	 * A store whose saves are recorded.
	 *
	 * @return ReportResultStore
	 */
	private function store(): ReportResultStore {
		$this->saved = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options): ObjectEntity {
			$this->saved[] = [$object, $options];
			return new ObjectEntity();
		});
		return new ReportResultStore($objects);
	}//end store()

	/**
	 * A template that counts cases and stores its results.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'id' => 'tpl-1',
			'name' => 'Daily figures',
			'dataSource' => ['register' => 'zaken', 'schema' => 'case'],
			'result' => ['schema' => 'report-result'],
			'parameters' => ['team' => 'north'],
		];
	}//end template()

	/**
	 * Resolved sections as the generator hands them over.
	 *
	 * @param int $open The open count.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function resolved(int $open): array {
		return [[
			'widget' => ['title' => 'By status', 'type' => 'grouped', 'subtitle' => '2026'],
			'data' => ['groups' => [['key' => 'open', 'value' => $open], ['key' => 'closed', 'value' => 9]]],
		]];
	}//end resolved()

	/**
	 * Scenario "Result stored": one object with the template, period, parameters and figures.
	 *
	 * @return void
	 */
	public function testARunStoresOneObjectWithItsFigures(): void {
		$this->store()->store(run: ['template' => self::template(), 'period' => new ReportPeriod('2026-01-01', '2026-12-31'), 'format' => 'pdf'], resolved: self::resolved(open: 4));

		$this->assertCount(1, $this->saved);
		[$object, $options] = $this->saved[0];
		$this->assertSame(['zaken', 'report-result'], [$options->target->register, $options->target->schema]);
		$this->assertSame(['id' => 'tpl-1', 'name' => 'Daily figures'], $object['template']);
		$this->assertSame('2026-01-01', $object['period']['from']);
		$this->assertSame('2026-12-31', $object['period']['to']);
		$this->assertSame(['team' => 'north'], $object['parameters']);
		$this->assertSame('pdf', $object['format']);
		$this->assertSame([['key' => 'open', 'value' => 4], ['key' => 'closed', 'value' => 9]], $object['figures'][0]['groups']);
		$this->assertSame('By status', $object['figures'][0]['title']);
	}//end testARunStoresOneObjectWithItsFigures()

	/**
	 * Scenario "Stored results are not changed": a later run with other data stores a new object, the first keeps its figures.
	 *
	 * @return void
	 */
	public function testALaterRunDoesNotChangeAStoredResult(): void {
		$store = $this->store();
		$period = new ReportPeriod('2026-01-01', '2026-12-31');
		$store->store(run: ['template' => self::template(), 'period' => $period, 'format' => 'csv'], resolved: self::resolved(open: 4));
		$store->store(run: ['template' => self::template(), 'period' => $period, 'format' => 'csv'], resolved: self::resolved(open: 7));

		$this->assertCount(2, $this->saved);
		$this->assertSame(4, $this->saved[0][0]['figures'][0]['groups'][0]['value']);
		$this->assertSame(7, $this->saved[1][0]['figures'][0]['groups'][0]['value']);
		$this->assertNull($this->saved[0][1]->uuid, 'every run creates a new object');
	}//end testALaterRunDoesNotChangeAStoredResult()

	/**
	 * Without a `result` block nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutAResultBlockNothingIsStored(): void {
		$template = self::template();
		unset($template['result']);
		$this->store()->store(run: ['template' => $template, 'period' => new ReportPeriod('2026-01-01', '2026-12-31'), 'format' => 'pdf'], resolved: self::resolved(open: 4));

		$this->assertSame([], $this->saved);
	}//end testWithoutAResultBlockNothingIsStored()

	/**
	 * The result block's own register wins over the data source's.
	 *
	 * @return void
	 */
	public function testTheResultBlocksRegisterWins(): void {
		$template = self::template();
		$template['result'] = ['register' => 'archive', 'schema' => 'report-result'];

		$this->assertSame(['register' => 'archive', 'schema' => 'report-result'], $this->store()->target(template: $template));
	}//end testTheResultBlocksRegisterWins()

	/**
	 * A result block without a schema is refused.
	 *
	 * @return void
	 */
	public function testAResultWithoutSchemaIsRefused(): void {
		$template = self::template();
		$template['result'] = ['register' => 'archive'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`result` MUST name a `schema`');
		$this->store()->target(template: $template);
	}//end testAResultWithoutSchemaIsRefused()
}//end class
