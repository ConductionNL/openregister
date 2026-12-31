<?php

/**
 * Unit tests for FlowDefinitions, the flow engine's port for installing and maintaining flow definitions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Flow\FlowCaller;
use OCA\OpenRegister\Service\Flow\FlowDefinitionVersions;
use OCA\OpenRegister\Service\Flow\FlowDefinitions;
use OCA\OpenRegister\Service\Flow\FlowNewOwnership;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionVersions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNewOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowDefinitionsTest extends TestCase {

	/**
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface $mapper;

	/**
	 * @var FlowServiceInterface&MockObject
	 */
	private FlowServiceInterface $flows;

	/**
	 * @var FlowVersionServiceInterface&MockObject
	 */
	private FlowVersionServiceInterface $versions;

	/**
	 * @var FlowVersionMapperInterface&MockObject
	 */
	private FlowVersionMapperInterface $published;

	/**
	 * @var FlowCaller&MockObject
	 */
	private FlowCaller $caller;

	/**
	 * @var ActiveOrganisationReaderInterface&MockObject
	 */
	private ActiveOrganisationReaderInterface $active;

	/**
	 * @var DefaultOrganisationInterface&MockObject
	 */
	private DefaultOrganisationInterface $defaults;

	/**
	 * The port under test.
	 *
	 * @var FlowDefinitions
	 */
	private FlowDefinitions $definitions;

	/**
	 * Build the port over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper        = $this->createMock(FlowMapperInterface::class);
		$this->flows         = $this->createMock(FlowServiceInterface::class);
		$this->versions      = $this->createMock(FlowVersionServiceInterface::class);
		$this->published     = $this->createMock(FlowVersionMapperInterface::class);
		$this->caller        = $this->createMock(FlowCaller::class);
		$this->active        = $this->createMock(ActiveOrganisationReaderInterface::class);
		$this->defaults      = $this->createMock(DefaultOrganisationInterface::class);
		$this->definitions   = new FlowDefinitions(
			mapper: $this->mapper,
			flows: $this->flows,
			versions: new FlowDefinitionVersions(service: $this->versions, published: $this->published),
			owners: new FlowNewOwnership(
				caller: $this->caller,
				active: $this->active,
				defaults: $this->defaults
			)
		);
	}//end setUp()

	/**
	 * Capture the inserted flow.
	 *
	 * @param Flow|null $stored Set to the inserted flow.
	 *
	 * @return void
	 */
	private function captureInsert(?Flow &$stored): void {
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(static function (Flow $flow) use (&$stored): Flow {
			$stored = $flow;
			return $flow;
		});
	}//end captureInsert()

	/**
	 * A shipped flow lands disabled, for its app, owned by nobody, in the default organisation when none is active.
	 *
	 * @return void
	 */
	public function testInstallAShippedFlow(): void {
		$stored = null;
		$this->captureInsert(stored: $stored);
		$default = new Organisation();
		$default->setUuid('org-default');
		$this->active->method('activeOrganisationUuid')->willReturn(null);
		$this->defaults->method('ensureDefaultOrganisation')->willReturn($default);
		$this->caller->expects($this->never())->method('ownership');

		$uuid = $this->definitions->install(definition: ['uuid' => 'flow-1', 'name' => 'Intake', 'nodes' => [['id' => 'a']], 'enabled' => true], owner: 'zaakafhandel');

		$this->assertSame('flow-1', $uuid);
		$this->assertInstanceOf(Flow::class, $stored);
		$this->assertSame('zaakafhandel', $stored->getApp());
		$this->assertSame('Intake', $stored->getName());
		$this->assertSame([['id' => 'a']], $stored->getNodes());
		$this->assertFalse($stored->getEnabled());
		$this->assertNull($stored->getOwner());
		$this->assertSame('org-default', $stored->getOrganisation());
		$this->assertNull($stored->getAnnotations(), 'a field the definition does not hold keeps its default');
	}//end testInstallAShippedFlow()

	/**
	 * A shipped flow goes to the active organisation when there is one.
	 *
	 * @return void
	 */
	public function testInstallAShippedFlowInTheActiveOrganisation(): void {
		$stored = null;
		$this->captureInsert(stored: $stored);
		$this->active->method('activeOrganisationUuid')->willReturn('org-1');
		$this->defaults->expects($this->never())->method('ensureDefaultOrganisation');

		$this->definitions->install(definition: ['name' => 'Intake'], owner: 'zaakafhandel');

		$this->assertSame('org-1', $stored?->getOrganisation());
	}//end testInstallAShippedFlowInTheActiveOrganisation()

	/**
	 * A flow installed by the caller is the caller's, with a fresh uuid.
	 *
	 * @return void
	 */
	public function testInstallByTheCaller(): void {
		$stored = null;
		$this->captureInsert(stored: $stored);
		$this->caller->method('ownership')->willReturn(['owner' => 'alice', 'organisation' => 'org-1']);

		$uuid = $this->definitions->install(definition: ['name' => 'Imported', 'byCaller' => true], owner: 'openregister');

		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $uuid);
		$this->assertSame('alice', $stored?->getOwner());
		$this->assertSame('org-1', $stored?->getOrganisation());
	}//end testInstallByTheCaller()

	/**
	 * A flow installed by a caller without an organisation is refused, never stored for nobody.
	 *
	 * @return void
	 */
	public function testInstallByACallerWithoutOrganisationIsRefused(): void {
		$this->caller->method('ownership')->willReturn(['owner' => 'alice', 'organisation' => null]);
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(DoesNotExistException::class);
		$this->definitions->install(definition: ['name' => 'Imported', 'byCaller' => true], owner: 'openregister');
	}//end testInstallByACallerWithoutOrganisationIsRefused()

	/**
	 * A flow the caller brings in is checked against the caller's node rights first: a refused step stores nothing and
	 * reads no ownership; a shipped flow is never checked.
	 *
	 * @return void
	 */
	public function testInstallByTheCallerChecksTheStepsBeforeTheOwnership(): void {
		$mail = [['id' => 'mail', 'type' => 'openregister.send-email']];
		$this->flows->expects($this->once())->method('assertCallerMayAuthor')
			->with(['nodes' => $mail, 'edges' => []])
			->willThrowException(new FlowNodeRightRefused(nodeType: 'openregister.send-email', step: 'mail', right: 'flow.node.send-email'));
		$this->caller->expects($this->never())->method('ownership');
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(FlowNodeRightRefused::class);
		$this->definitions->install(definition: ['name' => 'Relay', 'nodes' => $mail, 'edges' => [], 'byCaller' => true], owner: 'openregister');
	}//end testInstallByTheCallerChecksTheStepsBeforeTheOwnership()

	/**
	 * A shipped flow (not by the caller) is not checked against the caller's node rights.
	 *
	 * @return void
	 */
	public function testAShippedFlowIsNotCheckedAgainstTheCallersRights(): void {
		$this->flows->expects($this->never())->method('assertCallerMayAuthor');
		$this->active->method('activeOrganisationUuid')->willReturn('org-1');
		$this->mapper->method('insert')->willReturnArgument(0);

		$this->definitions->install(definition: ['name' => 'Shipped', 'nodes' => [['id' => 'mail', 'type' => 'openregister.send-email']]], owner: 'app');
	}//end testAShippedFlowIsNotCheckedAgainstTheCallersRights()

	/**
	 * Update writes a change and skips a definition that changes nothing.
	 *
	 * @return void
	 */
	public function testUpdateWritesOnlyAChange(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('Intake');
		$this->mapper->method('findByUuid')->willReturn($flow);
		$this->mapper->expects($this->once())->method('update')->with($flow)->willReturn($flow);

		$this->assertFalse($this->definitions->update(uuid: 'flow-1', definition: ['name' => 'Intake']));
		$this->assertTrue($this->definitions->update(uuid: 'flow-1', definition: ['name' => 'Intake v2', 'enabled' => true]));

		$this->assertSame('Intake v2', $flow->getName());
		$this->assertTrue($flow->getEnabled());
	}//end testUpdateWritesOnlyAChange()

	/**
	 * Publish goes out as a first version or as a shipped update.
	 *
	 * @return void
	 */
	public function testPublishChoosesTheVersionPath(): void {
		$flow = new Flow();
		$this->mapper->method('findByUuid')->willReturn($flow);
		$version = new FlowVersion();
		$version->setVersion(4);
		$this->versions->expects($this->once())->method('publish')->with($flow)->willReturn($version);
		$this->versions->expects($this->once())->method('publishShippedUpdate')->with($flow)->willReturn(null);

		$this->assertSame(4, $this->definitions->publish(uuid: 'flow-1', shippedUpdate: false));
		$this->assertNull($this->definitions->publish(uuid: 'flow-1', shippedUpdate: true));
	}//end testPublishChoosesTheVersionPath()

	/**
	 * A shipped update answers the version it published.
	 *
	 * @return void
	 */
	public function testAShippedUpdateAnswersItsVersion(): void {
		$version = new FlowVersion();
		$version->setVersion(2);
		$this->mapper->method('findByUuid')->willReturn(new Flow());
		$this->versions->method('publishShippedUpdate')->willReturn($version);

		$this->assertSame(2, $this->definitions->publish(uuid: 'flow-1', shippedUpdate: true));
	}//end testAShippedUpdateAnswersItsVersion()

	/**
	 * Whether a flow is stored is read unscoped: not there is false, any other failure is thrown.
	 *
	 * @return void
	 */
	public function testIsStoredReadsUnscopedAndThrowsOtherFailures(): void {
		$this->mapper->method('findByUuid')->willReturnCallback(static fn (string $uuid): Flow => match ($uuid) {
			'flow-1' => new Flow(),
			'gone'   => throw new DoesNotExistException('gone'),
			default  => throw new RuntimeException('database is gone'),
		});
		$this->flows->expects($this->never())->method('find');

		$this->assertTrue($this->definitions->isStored(uuid: 'flow-1'));
		$this->assertFalse($this->definitions->isStored(uuid: 'gone'));
		$this->expectException(RuntimeException::class);
		$this->definitions->isStored(uuid: 'down');
	}//end testIsStoredReadsUnscopedAndThrowsOtherFailures()

	/**
	 * Remove counts a missing flow as gone and reports a failed delete.
	 *
	 * @return void
	 */
	public function testRemove(): void {
		$flow = new Flow();
		$this->mapper->method('findByUuid')->willReturnOnConsecutiveCalls($flow, $this->throwException(new DoesNotExistException('gone')), $flow);
		$this->flows->expects($this->exactly(2))->method('deleteStored')->willReturnOnConsecutiveCalls(null, $this->throwException(new RuntimeException('db')));

		$this->assertTrue($this->definitions->remove(uuid: 'flow-1'));
		$this->assertTrue($this->definitions->remove(uuid: 'gone'));
		$this->assertFalse($this->definitions->remove(uuid: 'flow-1'));
	}//end testRemove()

	/**
	 * Find reads through the organisation-scoped service, with the published version.
	 *
	 * @return void
	 */
	public function testFindIsScopedAndCarriesThePublishedVersion(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$version = new FlowVersion();
		$version->setVersion(3);
		$this->flows->method('find')->willReturnCallback(static function (string $uuid) use ($flow): Flow {
			if ($uuid !== 'flow-1') {
				throw new DoesNotExistException('No such flow');
			}

			return $flow;
		});
		$this->published->method('findPublished')->with('flow-1')->willReturn($version);

		$this->assertSame(3, $this->definitions->find(uuid: 'flow-1')['publishedVersion'] ?? null);
		$this->assertNull($this->definitions->find(uuid: 'other'));
	}//end testFindIsScopedAndCarriesThePublishedVersion()
}//end class
