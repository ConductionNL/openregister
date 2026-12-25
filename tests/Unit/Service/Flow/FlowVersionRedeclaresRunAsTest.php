<?php

/**
 * A new draft and a publish re-declare a flow's runAs for the acting user.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowDefinitionMapper;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowLifecycleGuard;
use OCA\OpenRegister\Service\Flow\FlowSemanticVersion;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionGraphs;
use OCA\OpenRegister\Service\Flow\FlowVersionRows;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class FlowVersionRedeclaresRunAsTest extends TestCase {

	/** @var FlowVersionMapper&MockObject */
	private FlowVersionMapper $versions;

	/** @var FlowMapper&MockObject */
	private FlowMapper $flows;

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	protected function setUp(): void {
		$this->versions = $this->createMock(FlowVersionMapper::class);
		$this->flows = $this->createMock(FlowMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
	}

	private function service(FlowTriggerValidatorInterface $validator): FlowVersionService {
		$graphs = new FlowVersionGraphs(
			new FlowDefinitionPin($this->createMock(FlowDefinitionMapper::class), $this->createMock(LoggerInterface::class)),
			$this->createMock(FlowLifecycleGuard::class),
			$this->createMock(FlowTriggerIndex::class),
			new FlowSemanticVersion(),
			null,
			$validator
		);

		return new FlowVersionService(
			new FlowVersionRows($this->versions, $this->flows, $this->db, $this->createMock(LoggerInterface::class)),
			$graphs
		);
	}

	private function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([]);
		$flow->setEdges([]);
		$flow->setVersion(1);
		$flow->setLifecycleStatus(FlowVersion::STATUS_PUBLISHED);

		return $flow;
	}

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-the-runas-user-publishes
	 */
	public function testANewDraftIsValidatedForTheActingUserBeforeItIsStored(): void {
		$flow = $this->flow();
		$validator = $this->createMock(FlowTriggerValidatorInterface::class);
		$validator->expects($this->once())->method('validate')->with($flow);
		$this->versions->method('highestVersion')->willReturn(1);
		$this->versions->expects($this->once())->method('insert')->willReturnArgument(0);

		$this->service(validator: $validator)->createDraft($flow);

		$this->assertSame(FlowVersion::STATUS_DRAFT, $flow->getLifecycleStatus());
	}

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-a-user-without-a-grant-cannot-keep-a-stale-stamp
	 */
	public function testAPublishByAUserWithoutAGrantIsRefusedBeforeAnythingIsWritten(): void {
		$flow = $this->flow();
		$flow->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
		$validator = $this->createMock(FlowTriggerValidatorInterface::class);
		$validator->expects($this->once())->method('validate')->willThrowException(new InvalidArgumentException('no grant'));
		$this->db->expects($this->never())->method('beginTransaction');
		$this->versions->expects($this->never())->method('insert');
		$this->versions->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);
		$this->service(validator: $validator)->publish($flow);
	}

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-a-user-without-a-grant-cannot-keep-a-stale-stamp
	 */
	public function testANewDraftByAUserWithoutAGrantIsRefusedBeforeAnythingIsWritten(): void {
		$flow = $this->flow();
		$validator = $this->createMock(FlowTriggerValidatorInterface::class);
		$validator->method('validate')->willThrowException(new InvalidArgumentException('no grant'));
		$this->versions->expects($this->never())->method('insert');
		$this->flows->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);
		$this->service(validator: $validator)->createDraft($flow);
	}
}
