<?php

/**
 * DeclarationChecksThroughPortTest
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
 * @spec exclude Unit test that the declaration-check listeners outside Core add their checks through the Kernel port.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener;
use OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener;
use OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener;
use OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener;
use OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidatorInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Schemas\RetentionAnnotationValidator;

/**
 * Each listener adds its checks, at its own slots, to any event that implements the Kernel port, not only to
 * Core's SchemaDeclarationChecksEvent; an event without the port is left alone.
 */
final class DeclarationChecksThroughPortTest extends TestCase {

	/**
	 * Every listener with the slots it fills, in order.
	 *
	 * @return array<string, array{string, list<int>}>
	 */
	public static function listeners(): array {
		return [
			'archival'       => [
				'archival',
				[SchemaDeclarationOrder::MDTO_MAPPING, SchemaDeclarationOrder::ARCHIVAL, SchemaDeclarationOrder::RETENTION],
			],
			'reference card' => ['reference-card', [SchemaDeclarationOrder::REFERENCE_CARD]],
			'unique hint'    => ['unique-hint', [SchemaDeclarationOrder::UNIQUE_HINT]],
			'mcp'            => ['mcp', [SchemaDeclarationOrder::MCP]],
			'aggregations'   => ['aggregations', [SchemaDeclarationOrder::AGGREGATIONS]],
			'widgets'        => ['widgets', [SchemaDeclarationOrder::WIDGETS, SchemaDeclarationOrder::GEO_FENCES]],
		];
	}//end listeners()

	/**
	 * Build the listener for a key of listeners().
	 *
	 * @param string $which The listener's key.
	 *
	 * @return IEventListener<Event>
	 */
	private function listener(string $which): IEventListener {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		return match ($which) {
			'archival'       => new ArchivalDeclarationChecksListener(logger: $logger, retention: new RetentionAnnotationValidator()),
			'reference-card' => new ReferenceCardDeclarationCheckListener(),
			'unique-hint'    => new UniqueHintDeclarationCheckListener(),
			'mcp'            => new McpDeclarationChecksListener(),
			'aggregations'   => new AggregationDeclarationCheckListener(logger: $logger),
			'widgets'        => new SearchDeclarationChecksListener(widgets: $this->createMock(originalClassName: WidgetAnnotationValidatorInterface::class)),
		};
	}//end listener()

	/**
	 * An event that only implements the port and records the slots it is given.
	 *
	 * @return SchemaDeclarationChecksInterface&Event
	 */
	private static function port(): SchemaDeclarationChecksInterface&Event {
		return new class () extends Event implements SchemaDeclarationChecksInterface {

			/**
			 * The slots added, in order.
			 *
			 * @var list<int>
			 */
			public array $positions = [];

			/**
			 * Record the slot.
			 *
			 * @param int     $position The slot.
			 * @param Closure $check    The check.
			 *
			 * @return void
			 */
			public function addAt(int $position, Closure $check): void {
				$this->positions[] = $position;
			}//end addAt()

			/**
			 * Add contributed at.
			 *
			 * @param int $position The position.
			 * @param \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule $rule The rule.
			 * @param \Psr\Log\LoggerInterface $logger The logger.
			 *
			 * @return void
			 */
			public function addContributedAt(
				int $position,
				\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule $rule,
				\Psr\Log\LoggerInterface $logger,
			): void {
				$this->positions[] = $position;
			}//end addContributedAt()

			/**
			 * No stored schema: the listeners here do not read it.
			 *
			 * @return Schema|null
			 */
			public function storedSchema(): ?Schema {
				return null;
			}//end storedSchema()

			/**
			 * Not a warn-only save: the listeners here do not read it.
			 *
			 * @return bool
			 */
			public function warnsOnUnlinkableNotificationActions(): bool {
				return false;
			}//end warnsOnUnlinkableNotificationActions()
		};
	}//end port()

	/**
	 * The listener fills its slots on a bare port.
	 *
	 * @param string    $which     The listener's key.
	 * @param list<int> $positions The slots it fills, in order.
	 *
	 * @return void
	 */
	#[DataProvider('listeners')]
	public function testTheListenerAddsItsChecksThroughThePort(string $which, array $positions): void {
		$port = self::port();
		$this->listener(which: $which)->handle($port);

		$this->assertSame(expected: $positions, actual: $port->positions);
	}//end testTheListenerAddsItsChecksThroughThePort()

	/**
	 * An event without the port is ignored without an error.
	 *
	 * @param string $which The listener's key.
	 *
	 * @return void
	 */
	#[DataProvider('listeners')]
	public function testAnEventWithoutThePortIsIgnored(string $which): void {
		$this->listener(which: $which)->handle(new Event());

		$this->addToAssertionCount(count: 1);
	}//end testAnEventWithoutThePortIsIgnored()
}//end class
