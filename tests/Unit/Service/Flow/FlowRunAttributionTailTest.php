<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAttribution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A scheduled run of a flow whose nodes declare no identity is attributed to nobody.
 */
#[CoversClass(FlowRunAttribution::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\ScheduleIdentityCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RunAttributionQuery::class)]
class FlowRunAttributionTailTest extends TestCase {

	/**
	 * Flow node lists that declare no run-as identity for a schedule.
	 *
	 * @return array<string, array{0: array<int, mixed>|null}>
	 */
	public static function undeclaringNodes(): array {
		return [
			'no nodes stored' => [null],
			'a schedule trigger whose config is not an object' => [[['id' => 'cron', 'type' => 'openregister.trigger-schedule', 'config' => 'every hour']]],
			'nodes that are not objects' => [['openregister.trigger-schedule', null, 7]],
		];
	}//end undeclaringNodes()

	/**
	 * Without a declaring node the scheduled run has no user and no declarer, but keeps the flow's organisation.
	 *
	 * @param array<int, mixed>|null $nodes The flow's nodes.
	 *
	 * @return void
	 */
	#[DataProvider('undeclaringNodes')]
	public function testAScheduledRunWithoutADeclaringNodeHasNoUser(?array $nodes): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-a');
		$flow->setNodes($nodes);

		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->with('flow-1')->willReturn($flow);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($flows): object {
				if ($id === FlowMapperInterface::class) {
					return $flows;
				}

				throw new RuntimeException('no ' . $id);
			}
		);

		$attribution = (new FlowRunAttribution($container, $this->createMock(LoggerInterface::class)))
			->resolve(flowId: 'flow-1', user: null, trigger: 'schedule');

		$this->assertNull($attribution['user']);
		$this->assertNull($attribution['declaredBy']);
		$this->assertSame('org-a', $attribution['organisation']);
	}//end testAScheduledRunWithoutADeclaringNodeHasNoUser()
}//end class
