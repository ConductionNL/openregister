<?php

/**
 * DeclarationCheckPortReadsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Unit test that the declaration checks which read the save's context read it through the Kernel port.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The notification, core and action-step checks work on any event that implements the Kernel port, and read the
 * stored schema and the warn-only flag from it when they run.
 */
final class DeclarationCheckPortReadsTest extends TestCase {

	/**
	 * A port that records the checks it is given and answers the given stored schema and flag, counting the reads.
	 *
	 * @param Schema|null $stored The stored schema it answers.
	 * @param bool        $warns  Whether the save only warns about unlinkable notification actions.
	 *
	 * @return SchemaDeclarationChecksInterface&Event
	 */
	private static function port(?Schema $stored=null, bool $warns=false): SchemaDeclarationChecksInterface&Event {
		return new class ($stored, $warns) extends Event implements SchemaDeclarationChecksInterface {

			/**
			 * The checks added, by slot.
			 *
			 * @var array<int, Closure>
			 */
			public array $checks = [];

			/**
			 * The advisory rules contributed, by slot.
			 *
			 * @var array<int, \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule>
			 */
			public array $contributed = [];

			/**
			 * How often each read was asked.
			 *
			 * @var array{stored: int, warns: int}
			 */
			public array $reads = ['stored' => 0, 'warns' => 0];

			/**
			 * Hold what the port answers.
			 *
			 * @param Schema|null $stored The stored schema.
			 * @param bool        $warns  The warn-only flag.
			 */
			public function __construct(private readonly ?Schema $stored, private readonly bool $warns) {
				parent::__construct();
			}

			/**
			 * Record the check.
			 *
			 * @param int     $position The slot.
			 * @param Closure $check    The check.
			 *
			 * @return void
			 */
			public function addAt(int $position, Closure $check): void {
				$this->checks[$position] = $check;
			}

			public function addContributedAt(int $position, \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule $rule, \Psr\Log\LoggerInterface $logger): void {
				$this->contributed[$position] = $rule;
			}

			/**
			 * The stored schema, counted.
			 *
			 * @return Schema|null
			 */
			public function storedSchema(): ?Schema {
				$this->reads['stored']++;
				return $this->stored;
			}

			/**
			 * The warn-only flag, counted.
			 *
			 * @return bool
			 */
			public function warnsOnUnlinkableNotificationActions(): bool {
				$this->reads['warns']++;
				return $this->warns;
			}
		};
	}//end port()

	/**
	 * The notification listener adds its check on a bare port and reads the flag only when the check runs.
	 *
	 * @return void
	 */
	public function testTheNotificationCheckReadsTheFlagFromThePortWhenItRuns(): void {
		$port = self::port(warns: true);
		(new NotificationDeclarationCheckListener(logger: $this->createMock(LoggerInterface::class)))->handle($port);

		$this->assertSame([SchemaDeclarationOrder::NOTIFICATIONS], array_keys($port->checks));
		$this->assertSame(0, $port->reads['warns']);

		($port->checks[SchemaDeclarationOrder::NOTIFICATIONS])(new Schema());
		$this->assertSame(1, $port->reads['warns']);
	}//end testTheNotificationCheckReadsTheFlagFromThePortWhenItRuns()

	/**
	 * The core listener fills its slots on a bare port, the declared-actions slot among them.
	 *
	 * @return void
	 */
	public function testTheCoreListenerFillsItsSlotsOnABarePort(): void {
		$port = self::port();
		(new SchemaDeclarationChecksListener(
			logger: $this->createMock(LoggerInterface::class),
			container: $this->createMock(ContainerInterface::class)
		))->handle($port);

		$this->assertContains(SchemaDeclarationOrder::LIFECYCLE, array_keys($port->checks));
		$this->assertContains(SchemaDeclarationOrder::DECLARED_ACTIONS, array_keys($port->checks));
		$this->assertSame(['x-openregister-party'], array_map(static fn ($rule): string => $rule->key, array_values($port->contributed)));
		$this->assertSame([SchemaDeclarationOrder::PARTY], array_keys($port->contributed));
	}//end testTheCoreListenerFillsItsSlotsOnABarePort()

	/**
	 * The action-step check hands the rights guard the stored configuration the port answers.
	 *
	 * @return void
	 */
	public function testTheActionStepCheckComparesWithThePortsStoredSchema(): void {
		$stored = new Schema();
		$stored->setConfiguration(['x-openregister-action' => ['before']]);
		$port = self::port(stored: $stored);

		$guard = $this->createMock(FlowNodeRightsGuardInterface::class);
		$guard->expects($this->once())->method('assertCallerMayDeclareActionSteps')->with(
			['x-openregister-action' => ['after']],
			['x-openregister-action' => ['before']]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): ?object => $id === FlowNodeRightsGuardInterface::class ? $guard : null
		);

		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-action' => ['after']]);
		$check = (new SchemaActionStepDeclarationCheck(logger: $this->createMock(LoggerInterface::class), container: $container))->check(event: $port);
		$check($schema);

		$this->assertSame(1, $port->reads['stored']);
	}//end testTheActionStepCheckComparesWithThePortsStoredSchema()
}//end class
