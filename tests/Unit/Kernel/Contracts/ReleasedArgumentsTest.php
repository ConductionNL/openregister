<?php

/**
 * ReleasedArguments reads a released signature's separate arguments back from one variadic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use Error;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Event\AgentRunRequestedEvent;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCP\IDBConnection;

/**
 * Named arguments are read by name, positional ones by their place in the release's list.
 */
#[CoversClass(ReleasedArguments::class)]
#[UsesClass(AgentRunRequestedEvent::class)]
#[UsesClass(LeafDescriptor::class)]
#[UsesClass(FlowMapper::class)]
#[UsesClass(ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\LeafAvailability::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\LeafIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\LeafRendering::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowListScope::class)]
class ReleasedArgumentsTest extends TestCase {

	private const DEFAULTS = ['first' => null, 'second' => 2, 'third' => []];

	/**
	 * Collects its trailing arguments the way the released signatures do.
	 *
	 * @param mixed ...$released The released arguments.
	 *
	 * @return array<string,mixed>
	 */
	private static function call(mixed ...$released): array {
		return ReleasedArguments::read(given: $released, defaults: self::DEFAULTS)->all();
	}

	public function testNothingGivenIsEveryDefault(): void {
		$this->assertSame(self::DEFAULTS, self::call());
	}

	public function testNamedArgumentsAreReadByName(): void {
		$this->assertSame(['first' => null, 'second' => 2, 'third' => ['x']], self::call(third: ['x']));
	}

	public function testPositionalArgumentsAreReadInTheReleasesOrder(): void {
		$this->assertSame(['first' => 'a', 'second' => 5, 'third' => []], self::call('a', 5));
	}

	public function testPositionalThenNamedCombine(): void {
		$this->assertSame(['first' => 'a', 'second' => 2, 'third' => ['y']], self::call('a', third: ['y']));
	}

	public function testPositionalArgumentsPastTheListAreDropped(): void {
		$this->assertSame(['first' => 'a', 'second' => 5, 'third' => [1], ], self::call('a', 5, [1], 'extra'));
	}

	public function testGetReadsOneArgument(): void {
		$this->assertSame(5, ReleasedArguments::read(given: ['second' => 5], defaults: self::DEFAULTS)->get('second'));
	}

	public function testAnUnknownNameFailsAsAPlainSignatureWould(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown named parameter $fourth');
		self::call(fourth: 1);
	}

	public function testANameAlsoGivenByPositionFails(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Named parameter $first overwrites previous argument');
		self::call('a', first: 'b');
	}

	public function testAnAgentRunEventRefusesANameTheReleaseDidNotTake(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown named parameter $agentId');
		new AgentRunRequestedEvent(subjectUuid: 'u', agentId: 'a');
	}

	public function testALeafDescriptorRefusesANameTheFlatFormDoesNotHave(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown named parameter $title');
		new LeafDescriptor(id: 'x', label: 'X', icon: 'X', title: 'X');
	}

	public function testALeafDescriptorReadsTheFlatFormByPositionAfterItsFourSlots(): void {
		$leaf = new LeafDescriptor(null, [LeafDescriptor::KIND_RENDER_SURFACE], null, null, 'mail', 'Mail', 'Email', 'mail', 'comms');

		$this->assertSame(['mail', 'Mail', 'Email', 'comms'], [$leaf->getId(), $leaf->getLabel(), $leaf->getIcon(), $leaf->getGroup()]);
	}

	public function testFindAllFlowsRefusesANameTheReleaseDidNotTake(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown named parameter $owner');
		(new FlowMapper($this->createMock(IDBConnection::class)))->findAllFlows(owner: 'u');
	}
}//end class
