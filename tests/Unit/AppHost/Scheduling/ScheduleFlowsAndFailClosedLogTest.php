<?php

/**
 * The schedule flows an app release owns, keyed by uuid, and the one error
 * line a schema with a broken confidentiality block gets per request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ScheduleFlowStore::ofApplication and ConfidentialityReadGate::logFailClosed.
 */
#[CoversClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore::class)]
#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ScheduleFlowsAndFailClosedLogTest extends TestCase {

	private static function flow(string $uuid): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);

		return $flow;
	}//end flow()

	public function testTheApplicationsScheduleFlowsAreKeyedByUuid(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->once())->method('findAllFlows')->willReturnCallback(
			static function (FlowSelection $selection, ListQuery $query): array {
				self::assertSame(Flow::APP_MANIFEST_SCHEDULE, $selection->app);
				self::assertSame('crm', $selection->applicationSlug);
				self::assertSame(1000, $query->limit);
				return [self::flow('f-1'), self::flow('f-2')];
			}
		);
		$store = new ScheduleFlowStore(
			$mapper,
			$this->createMock(FlowVersionServiceInterface::class),
			$this->createMock(FlowServiceInterface::class),
			$this->createMock(FlowTriggerValidatorInterface::class)
		);

		$flows = $store->ofApplication('crm');

		$this->assertSame(['f-1', 'f-2'], array_keys($flows));
		$this->assertSame('f-2', $flows['f-2']->getUuid());
	}//end testTheApplicationsScheduleFlowsAreKeyedByUuid()

	public function testAnApplicationWithoutScheduleFlowsHasNone(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findAllFlows')->willReturn([]);
		$store = new ScheduleFlowStore(
			$mapper,
			$this->createMock(FlowVersionServiceInterface::class),
			$this->createMock(FlowServiceInterface::class),
			$this->createMock(FlowTriggerValidatorInterface::class)
		);

		$this->assertSame([], $store->ofApplication('crm'));
	}//end testAnApplicationWithoutScheduleFlowsHasNone()

	private static function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);

		return $schema;
	}//end schema()

	public function testABrokenBlockIsLoggedOncePerSchemaWithItsErrors(): void {
		$slug   = 'zaak-' . bin2hex(random_bytes(6));
		$rule   = ConfidentialityRule::fromBlock(['tiers' => [], 'tierProperty' => 'tier', 'groundProperty' => 'grond'], []);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[Confidentiality] Invalid confidentiality annotation on schema "{schema}"; objects with a tier stay hidden until fixed: {errors}',
			['schema' => $slug, 'errors' => implode('; ', $rule->errors())]
		);

		$this->assertTrue($rule->failsClosed());
		$this->assertGreaterThan(1, count($rule->errors()));
		ConfidentialityReadGate::logFailClosed($logger, self::schema($slug), $rule);
		ConfidentialityReadGate::logFailClosed($logger, self::schema($slug), $rule);
	}//end testABrokenBlockIsLoggedOncePerSchemaWithItsErrors()

	public function testEachBrokenSchemaGetsItsOwnLine(): void {
		$rule   = ConfidentialityRule::fromBlock('geheim', []);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error');

		ConfidentialityReadGate::logFailClosed($logger, self::schema('a-' . bin2hex(random_bytes(6))), $rule);
		ConfidentialityReadGate::logFailClosed($logger, self::schema('b-' . bin2hex(random_bytes(6))), $rule);
	}//end testEachBrokenSchemaGetsItsOwnLine()

	public function testASoundBlockLogsNothing(): void {
		$rule   = ConfidentialityRule::fromBlock(
			['tiers' => ['public', 'confidential'], 'tierProperty' => 'tier', 'clearance' => ['confidential' => 'raadsleden']],
			['tier' => ['type' => 'string']]
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertFalse($rule->failsClosed());
		ConfidentialityReadGate::logFailClosed($logger, self::schema('c-' . bin2hex(random_bytes(6))), $rule);
	}//end testASoundBlockLogsNothing()
}//end class
