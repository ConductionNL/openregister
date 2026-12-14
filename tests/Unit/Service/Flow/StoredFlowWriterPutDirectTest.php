<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowPublishOptions;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Service\Flow\StoredFlowWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * StoredFlowWriter::put called directly: a new uuid is created, validated, inserted and
 * published; a stored flow with the same graph is updated in place without a new version;
 * a stored flow whose graph changed is republished (through a draft when it was published),
 * keeping the stored owner.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class StoredFlowWriterPutDirectTest extends TestCase {

	/** @var list<string> */
	private array $calls = [];

	private ?string $publishedBy = null;

	private function definition(array $nodes = [['id' => 'harvest']], string $cron = '0 * * * *'): array {
		return [
			'name'         => 'Harvest source',
			'app'          => 'openregister',
			'cron'         => $cron,
			'nodes'        => $nodes,
			'edges'        => [],
			'enabled'      => 1,
			'organisation' => 'org-1',
		];
	}//end definition()

	private function writer(?Flow $stored, bool $validatorRefuses = false): StoredFlowWriter {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid) use ($stored): Flow {
			$this->calls[] = 'find';
			if ($stored === null) {
				throw new DoesNotExistException('none');
			}
			return $stored;
		});
		$mapper->method('insert')->willReturnCallback(function (Flow $flow): Flow {
			$this->calls[] = 'insert';
			return $flow;
		});
		$mapper->method('update')->willReturnCallback(function (Flow $flow): Flow {
			$this->calls[] = 'update';
			return $flow;
		});

		$versions = $this->createMock(FlowVersionServiceInterface::class);
		$versions->method('publish')->willReturnCallback(function (Flow $flow, FlowPublishOptions $options): FlowVersion {
			$this->calls[] = 'publish';
			$this->publishedBy = $options->publishedBy;
			return new FlowVersion();
		});
		$versions->method('createDraft')->willReturnCallback(function (Flow $flow): FlowVersion {
			$this->calls[] = 'draft';
			return new FlowVersion();
		});

		$validator = $this->createMock(FlowTriggerValidatorInterface::class);
		$validator->method('validate')->willReturnCallback(function (Flow $flow) use ($validatorRefuses): void {
			$this->calls[] = 'validate';
			if ($validatorRefuses === true) {
				throw new RuntimeException('bad cron');
			}
		});

		return new StoredFlowWriter($mapper, $versions, $this->createMock(FlowServiceInterface::class), $validator);
	}//end writer()

	private function stored(string $owner = 'admin', string $status = FlowVersion::STATUS_DRAFT): Flow {
		$flow = new Flow();
		$flow->setUuid('f-1');
		$flow->setName('Old name');
		$flow->setNodes([['id' => 'harvest']]);
		$flow->setEdges([]);
		$flow->setCron('0 * * * *');
		$flow->setOwner($owner);
		$flow->setLifecycleStatus($status);
		return $flow;
	}//end stored()

	public function testANewUuidIsCreatedValidatedInsertedAndPublished(): void {
		$uuid = $this->writer(null)->put('new-1', $this->definition(), 'sanne');

		$this->assertSame('new-1', $uuid);
		$this->assertSame(['find', 'validate', 'insert', 'publish'], $this->calls);
		$this->assertSame('sanne', $this->publishedBy);
	}//end testANewUuidIsCreatedValidatedInsertedAndPublished()

	public function testAnEmptyUuidIsNotLookedUp(): void {
		$this->writer(null)->put('', $this->definition(), 'sanne');
		$this->assertSame(['validate', 'insert', 'publish'], $this->calls);
	}//end testAnEmptyUuidIsNotLookedUp()

	public function testARefusedDefinitionIsNeitherInsertedNorPublished(): void {
		try {
			$this->writer(null, true)->put('new-1', $this->definition(), 'sanne');
			$this->fail('a refused definition was stored');
		} catch (RuntimeException $e) {
			$this->assertSame('bad cron', $e->getMessage());
		}
		$this->assertSame(['find', 'validate'], $this->calls);
	}//end testARefusedDefinitionIsNeitherInsertedNorPublished()

	public function testTheSameGraphIsUpdatedInPlaceWithoutANewVersion(): void {
		$stored = $this->stored();
		$uuid = $this->writer($stored)->put('f-1', $this->definition(), 'sanne');

		$this->assertSame('f-1', $uuid);
		$this->assertSame(['find', 'update'], $this->calls);
		$this->assertSame('Harvest source', $stored->getName());
		$this->assertSame(Flow::TRIGGER_SCHEDULE, $stored->getTrigger());
		$this->assertSame('admin', $stored->getOwner());
		$this->assertSame('org-1', $stored->getOrganisation());
		$this->assertTrue($stored->getEnabled());
	}//end testTheSameGraphIsUpdatedInPlaceWithoutANewVersion()

	public function testAChangedGraphOfADraftIsRepublishedByTheStoredOwner(): void {
		$stored = $this->stored();
		$this->writer($stored)->put('f-1', $this->definition([['id' => 'harvest'], ['id' => 'map']]), 'sanne');

		$this->assertSame(['find', 'validate', 'update', 'publish'], $this->calls);
		$this->assertSame('admin', $this->publishedBy);
		$this->assertSame([['id' => 'harvest'], ['id' => 'map']], $stored->getNodes());
	}//end testAChangedGraphOfADraftIsRepublishedByTheStoredOwner()

	public function testAChangedCronOfAPublishedFlowOpensADraftFirst(): void {
		$stored = $this->stored('admin', FlowVersion::STATUS_PUBLISHED);
		$this->writer($stored)->put('f-1', $this->definition(cron: '*/5 * * * *'), 'sanne');

		$this->assertSame(['find', 'draft', 'validate', 'update', 'publish'], $this->calls);
		$this->assertSame('*/5 * * * *', $stored->getCron());
	}//end testAChangedCronOfAPublishedFlowOpensADraftFirst()

	public function testAStoredFlowWithoutAnOwnerTakesTheCaller(): void {
		$stored = $this->stored();
		$stored->setOwner(null);
		$this->writer($stored)->put('f-1', $this->definition([['id' => 'other']]), 'sanne');

		$this->assertSame('sanne', $stored->getOwner());
		$this->assertSame('sanne', $this->publishedBy);
	}//end testAStoredFlowWithoutAnOwnerTakesTheCaller()
}//end class
