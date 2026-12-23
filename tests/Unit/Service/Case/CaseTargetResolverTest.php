<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Service\Case\Nodes\CaseTargetResolver;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
 */
class CaseTargetResolverTest extends TestCase {

	private function targets(): CaseTargetResolver {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new CaseTargetResolver(l10n: $l10n);
	}

	public function testAnItemsOwnObjectCarriesItsRegisterAndSchema(): void {
		$items = [[FlowItems::JSON => ['uuid' => 'u1', '@self' => ['register' => '3', 'schema' => 4]]]];
		$targets = $this->targets()->targets(items: $items, config: []);

		$this->assertSame(['u1'], array_keys($targets));
		$this->assertSame(3, $targets['u1']->registerId);
		$this->assertSame(4, $targets['u1']->schemaId);
	}

	public function testAConfiguredOtherObjectIsAnchoredToNeither(): void {
		$items = [[FlowItems::JSON => ['uuid' => 'u1', '@self' => ['register' => 3, 'schema' => 4]]]];
		$targets = $this->targets()->targets(items: $items, config: ['uuid' => 'other']);

		$this->assertSame(['other'], array_keys($targets));
		$this->assertNull($targets['other']->registerId);
		$this->assertNull($targets['other']->schemaId);
	}

	public function testTheSameObjectTwiceIsOneTarget(): void {
		$item = [FlowItems::JSON => ['uuid' => 'u1']];

		$this->assertCount(1, $this->targets()->targets(items: [$item, $item], config: []));
	}

	public function testAnItemWithoutAnObjectIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->targets()->targets(items: [[FlowItems::JSON => []]], config: []);
	}
}
