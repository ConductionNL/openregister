<?php

/**
 * Unit tests for FlowNewOwnership, who a newly installed flow belongs to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Service\Flow\FlowCaller;
use OCA\OpenRegister\Service\Flow\FlowNewOwnership;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNewOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class FlowNewOwnershipTest extends TestCase {

	private FlowCaller&MockObject $caller;

	private ActiveOrganisationReaderInterface&MockObject $active;

	private DefaultOrganisationInterface&MockObject $defaults;

	private FlowNewOwnership $owners;

	protected function setUp(): void {
		$this->caller   = $this->createMock(FlowCaller::class);
		$this->active   = $this->createMock(ActiveOrganisationReaderInterface::class);
		$this->defaults = $this->createMock(DefaultOrganisationInterface::class);
		$this->owners   = new FlowNewOwnership(caller: $this->caller, active: $this->active, defaults: $this->defaults);
	}

	/**
	 * A shipped flow belongs to nobody personally, in the active organisation.
	 */
	public function testAShippedFlowGoesToTheActiveOrganisation(): void {
		$this->active->method('activeOrganisationUuid')->willReturn('org-1');
		$this->defaults->expects($this->never())->method('ensureDefaultOrganisation');
		$this->caller->expects($this->never())->method('ownership');

		$this->assertSame(['owner' => null, 'organisation' => 'org-1'], $this->owners->of(byCaller: false));
	}

	/**
	 * Without an active organisation a shipped flow goes to the default one.
	 */
	public function testAShippedFlowFallsBackToTheDefaultOrganisation(): void {
		$default = new Organisation();
		$default->setUuid('org-default');
		$this->active->method('activeOrganisationUuid')->willReturn(null);
		$this->defaults->method('ensureDefaultOrganisation')->willReturn($default);

		$this->assertSame(['owner' => null, 'organisation' => 'org-default'], $this->owners->of(byCaller: false));
	}

	/**
	 * A flow the caller brings in belongs to the caller.
	 */
	public function testACallersFlowBelongsToTheCaller(): void {
		$this->caller->method('ownership')->willReturn(['owner' => 'alice', 'organisation' => 'org-1']);
		$this->active->expects($this->never())->method('activeOrganisationUuid');

		$this->assertSame(['owner' => 'alice', 'organisation' => 'org-1'], $this->owners->of(byCaller: true));
	}

	/**
	 * A caller without an owner or organisation is refused: the flow would belong to nobody.
	 */
	public function testACallerWithoutAnOrganisationIsRefused(): void {
		$this->caller->method('ownership')->willReturn(['owner' => 'alice', 'organisation' => null]);

		$this->expectException(DoesNotExistException::class);
		$this->owners->of(byCaller: true);
	}
}
