<?php

/**
 * Whether a case sentry's on-part occurred at a moment: a plan-item event by
 * the state of the item it names, any other event by the event catalog's
 * aliases of what was dispatched.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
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

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use OCA\OpenRegister\Service\Case\CaseSentryMoment;
use OCA\OpenRegister\Service\Case\CaseSentryOnPart;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * CaseSentryOnPart::occurred.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseSentryOnPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseSentryMoment::class)]
class CaseSentryOnPartOccurredTest extends TestCase {

	private function onPart(): CaseSentryOnPart {
		$catalog = $this->createMock(EventCatalogService::class);
		$catalog->method('aliasesFor')->willReturnCallback(static fn (string $dispatched): array => match ($dispatched) {
			'object.created' => ['object.created', 'ObjectCreatedEvent'],
			default => [$dispatched],
		});

		return new CaseSentryOnPart($catalog);
	}//end onPart()

	/**
	 * A moment whose plan tree holds those item keys in those states.
	 *
	 * @param string|null           $event  The dispatched event.
	 * @param array<string, string> $states Item key => state.
	 *
	 * @return CaseSentryMoment
	 */
	private function moment(?string $event, array $states=[]): CaseSentryMoment {
		$tree = $this->createMock(CasePlanTree::class);
		$tree->method('keyHasState')->willReturnCallback(static fn (string $key, string $state): bool => ($states[$key] ?? null) === $state);

		return new CaseSentryMoment($tree, $event, []);
	}//end moment()

	public function testAnEventOnPartOccursWhenTheDispatchedEventIsOneOfItsAliases(): void {
		$onPart = ['event' => ' object.created '];

		$this->assertTrue($this->onPart()->occurred($onPart, $this->moment('ObjectCreatedEvent')));
		$this->assertTrue($this->onPart()->occurred($onPart, $this->moment('object.created')));
	}//end testAnEventOnPartOccursWhenTheDispatchedEventIsOneOfItsAliases()

	public function testAnotherOrNoDispatchedEventDoesNotSatisfyIt(): void {
		$onPart = ['event' => 'object.created'];

		$this->assertFalse($this->onPart()->occurred($onPart, $this->moment('object.updated')));
		$this->assertFalse($this->onPart()->occurred($onPart, $this->moment(null)));
	}//end testAnotherOrNoDispatchedEventDoesNotSatisfyIt()

	public function testAnOnPartWithoutAnEventNeverOccurs(): void {
		$moment = $this->moment('object.created', ['intake' => CaseItem::STATE_COMPLETED]);

		$this->assertFalse($this->onPart()->occurred(['event' => '  '], $moment));
		$this->assertFalse($this->onPart()->occurred(['item' => 'intake'], $moment));
		$this->assertFalse($this->onPart()->occurred('object.created', $moment));
		$this->assertFalse($this->onPart()->occurred(['event' => ''], $this->moment('')));
	}//end testAnOnPartWithoutAnEventNeverOccurs()

	public function testAPlanItemEventOccursWhenItsItemReachedThatState(): void {
		$moment = $this->moment(null, ['intake' => CaseItem::STATE_COMPLETED, 'review' => CaseItem::STATE_TERMINATED]);

		$this->assertTrue($this->onPart()->occurred(['event' => 'case.item.completed', 'item' => ' intake '], $moment));
		$this->assertTrue($this->onPart()->occurred(['event' => 'case.item.terminated', 'item' => 'review'], $moment));
		$this->assertFalse($this->onPart()->occurred(['event' => 'case.item.completed', 'item' => 'review'], $moment));
		$this->assertFalse($this->onPart()->occurred(['event' => 'case.item.disabled', 'item' => 'intake'], $moment));
	}//end testAPlanItemEventOccursWhenItsItemReachedThatState()

	public function testAPlanItemEventIsNotMatchedByTheDispatchedEvent(): void {
		$moment = $this->moment('case.item.completed', []);

		$this->assertFalse($this->onPart()->occurred(['event' => 'case.item.completed', 'item' => 'intake'], $moment));
	}//end testAPlanItemEventIsNotMatchedByTheDispatchedEvent()

	public function testAPlanItemEventWithoutAnItemNeverOccurs(): void {
		$moment = $this->moment(null, ['' => CaseItem::STATE_COMPLETED]);

		$this->assertFalse($this->onPart()->occurred(['event' => 'case.item.completed', 'item' => ' '], $moment));
		$this->assertFalse($this->onPart()->occurred(['event' => 'case.item.completed'], $moment));
	}//end testAPlanItemEventWithoutAnItemNeverOccurs()
}//end class
