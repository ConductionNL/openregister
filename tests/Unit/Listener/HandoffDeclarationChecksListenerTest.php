<?php

/**
 * HandoffDeclarationChecksListenerTest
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Closure;
use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\HandoffDeclarationChecksListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Integrations contributes the hand-off checks in their own slots.
 */
#[CoversClass(\OCA\OpenRegister\Listener\HandoffDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\HandoffDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffContractBindingValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffKindBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffKindContracts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\HandoffDeclarationValidators::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
class HandoffDeclarationChecksListenerTest extends TestCase {

	public function testItContributesTheHandoffSlots(): void {
		$event = new SchemaDeclarationChecksEvent();
		(new HandoffDeclarationChecksListener())->handle(event: $event);

		$this->assertSame(
			[SchemaDeclarationOrder::HANDOFF, SchemaDeclarationOrder::HANDOFF_CONTRACT],
			array_map(static fn ($check): int => $check->position(), $event->checks())
		);
	}//end testItContributesTheHandoffSlots()

	public function testTheContractSlotRefusesAnIncompleteBinding(): void {
		$event = new SchemaDeclarationChecksEvent();
		(new HandoffDeclarationChecksListener())->handle(event: $event);
		$schema = new Schema();
		$schema->setSlug('meldingen');
		$schema->setConfiguration(['implements' => ['https://openregister.app/ns#Case'], 'handoffContract' => ['https://openregister.app/ns#Case' => []]]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('handoffContract: handoff-contract-incomplete: ');
		$event->checks()[1]->check(schema: $schema, discarded: new DiscardedAnnotations());
	}//end testTheContractSlotRefusesAnIncompleteBinding()

	public function testItAddsThroughCoresPort(): void {
		$positions = [];
		$port = new class ($positions) extends Event implements SchemaDeclarationChecksInterface {
			/**
			 * @param array<int, int> $positions The slots added, by reference.
			 */
			public function __construct(private array &$positions) {
				parent::__construct();
			}

			public function addAt(int $position, Closure $check): void {
				$this->positions[] = $position;
			}

			public function addContributedAt(int $position, \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule $rule, \Psr\Log\LoggerInterface $logger): void {
				$this->positions[] = $position;
			}

			public function storedSchema(): ?Schema {
				return null;
			}

			public function warnsOnUnlinkableNotificationActions(): bool {
				return false;
			}
		};

		(new HandoffDeclarationChecksListener())->handle(event: $port);

		$this->assertSame([SchemaDeclarationOrder::HANDOFF, SchemaDeclarationOrder::HANDOFF_CONTRACT], $positions);
	}//end testItAddsThroughCoresPort()

	public function testTheEventAddsAPositionedCheckForThePort(): void {
		$event = new SchemaDeclarationChecksEvent();
		$event->addAt(position: SchemaDeclarationOrder::MCP, check: static fn (Schema $schema): null => null);

		$this->assertInstanceOf(SchemaDeclarationChecksInterface::class, $event);
		$this->assertCount(1, $event->checks());
		$this->assertInstanceOf(PositionedDeclarationCheck::class, $event->checks()[0]);
		$this->assertSame(SchemaDeclarationOrder::MCP, $event->checks()[0]->position());
	}//end testTheEventAddsAPositionedCheckForThePort()

	public function testAnyOtherEventIsIgnored(): void {
		(new HandoffDeclarationChecksListener())->handle(event: new Event());

		$this->addToAssertionCount(1);
	}//end testAnyOtherEventIsIgnored()
}//end class
