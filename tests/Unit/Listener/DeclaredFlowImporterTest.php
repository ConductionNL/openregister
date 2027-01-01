<?php

/**
 * Unit tests for DeclaredFlowImporter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Listener\DeclaredFlowImporter;
use OCA\OpenRegister\Listener\DeclaredFlowParts;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DeclaredFlowImporter: inserting new declared flows, updating existing ones and skipping bad ones.
 */
class DeclaredFlowImporterTest extends TestCase {

	/**
	 * The flow mapper.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $flows;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The version service.
	 *
	 * @var FlowVersionServiceInterface&MockObject
	 */
	private FlowVersionServiceInterface&MockObject $versions;

	/**
	 * The node-rights guard.
	 *
	 * @var FlowNodeRightsGuardInterface&MockObject
	 */
	private FlowNodeRightsGuardInterface&MockObject $guard;

	/**
	 * Mock the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flows    = $this->createMock(FlowMapperInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->versions = $this->createMock(FlowVersionServiceInterface::class);
		$this->guard    = $this->createMock(FlowNodeRightsGuardInterface::class);
	}

	/**
	 * The importer over real parts and a container serving the version service and the guard.
	 *
	 * @return DeclaredFlowImporter
	 */
	private function importer(): DeclaredFlowImporter {
		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('getOrganisationForNewEntity')->willReturn('org-1');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				FlowVersionServiceInterface::class => $this->versions,
				FlowNodeRightsGuardInterface::class => $this->guard,
				TenancyInterface::class => $tenancy,
				default => throw new RuntimeException('no ' . $id),
			}
		);
		return new DeclaredFlowImporter(flows: $this->flows, parts: new DeclaredFlowParts(logger: $this->logger, container: $container));
	}

	/**
	 * A stored flow of app $app named $name on schema $schema.
	 *
	 * @param string $app    The app.
	 * @param string $name   The name.
	 * @param string $schema The trigger schema.
	 *
	 * @return Flow
	 */
	private function stored(string $app, string $name, string $schema): Flow {
		$flow = new Flow();
		$flow->setUuid('stored-' . $name);
		$flow->setApp($app);
		$flow->setName($name);
		$flow->setTriggerSchema($schema);
		$flow->setEnabled(true);
		$flow->setNodes([['id' => 'old']]);
		$flow->setEdges([]);
		return $flow;
	}

	/**
	 * A new declaration is inserted disabled under its app, published as version one and logged.
	 *
	 * @return void
	 */
	public function testANewDeclarationIsInserted(): void {
		$this->flows->expects($this->once())->method('findAllFlows')->willReturnCallback(
			function (FlowSelection $selection, ListQuery $query): array {
				$this->assertSame('zaken', $selection->app);
				return [$this->stored('zaken', 'intake', 'other-schema'), $this->stored('zaken', 'other', 'case')];
			}
		);
		$inserted = null;
		$this->flows->expects($this->once())->method('insert')->willReturnCallback(
			function (Flow $flow) use (&$inserted): Flow {
				$inserted = $flow;
				return $flow;
			}
		);
		$this->flows->expects($this->never())->method('update');
		$this->guard->expects($this->once())->method('assertCallerMayAuthor')->with(['nodes' => [['id' => 'n1']], 'edges' => []], null);
		$this->versions->expects($this->once())->method('publish');
		$this->logger->expects($this->once())->method('info')
			->with('[SchemaFlowImport] Imported declared flow "intake" for schema "case" (disabled until adopted).');

		$this->importer()->importAll([['name' => 'intake', 'app' => 'zaken', 'nodes' => [['id' => 'n1']]]], 'case');

		$this->assertSame('zaken', $inserted->getApp());
		$this->assertSame('intake', $inserted->getName());
		$this->assertSame('case', $inserted->getTriggerSchema());
		$this->assertFalse($inserted->getEnabled());
		$this->assertSame('org-1', $inserted->getOrganisation());
	}

	/**
	 * A declaration without an app belongs to openregister.
	 *
	 * @return void
	 */
	public function testTheDefaultAppIsOpenregister(): void {
		$this->flows->expects($this->once())->method('findAllFlows')->willReturnCallback(
			function (FlowSelection $selection): array {
				$this->assertSame('openregister', $selection->app);
				return [];
			}
		);
		$this->flows->expects($this->once())->method('insert')->willReturnArgument(0);
		$this->importer()->importAll([['name' => 'intake']], 'case');
	}

	/**
	 * A declaration that matches a stored flow by name and schema updates that flow and publishes the update.
	 *
	 * @return void
	 */
	public function testAnExistingFlowIsUpdated(): void {
		$existing = $this->stored('zaken', 'intake', 'case');
		$this->flows->method('findAllFlows')->willReturn([$existing]);
		$this->flows->expects($this->never())->method('insert');
		$this->flows->expects($this->once())->method('update')->with($existing)->willReturnArgument(0);
		$this->guard->expects($this->once())->method('assertCallerMayAuthor')
			->with(['nodes' => [['id' => 'new']], 'edges' => []], ['nodes' => [['id' => 'old']], 'edges' => []]);
		$this->versions->expects($this->once())->method('publishShippedUpdate')->with($existing);

		$this->importer()->importAll([['name' => 'intake', 'app' => 'zaken', 'nodes' => [['id' => 'new']], 'description' => 'v2']], 'case');

		$this->assertSame('v2', $existing->getDescription());
		$this->assertSame('stored-intake', $existing->getUuid());
		$this->assertTrue($existing->getEnabled());
	}

	/**
	 * An update that leaves the graph as stored is not re-checked against the node rights.
	 *
	 * @return void
	 */
	public function testAnUnchangedGraphIsNotRechecked(): void {
		$this->flows->method('findAllFlows')->willReturn([$this->stored('zaken', 'intake', 'case')]);
		$this->flows->expects($this->once())->method('update')->willReturnArgument(0);
		$this->guard->expects($this->never())->method('assertCallerMayAuthor');
		$this->importer()->importAll([['name' => 'intake', 'app' => 'zaken', 'nodes' => [['id' => 'old']]]], 'case');
	}

	/**
	 * A declaration the caller may not author, or one without a name, is skipped with a warning; the rest still import.
	 *
	 * @return void
	 */
	public function testABadDeclarationIsSkippedAndTheRestImport(): void {
		$this->flows->method('findAllFlows')->willReturn([]);
		$this->guard->method('assertCallerMayAuthor')->willReturnCallback(
			static function (array $document): void {
				if ($document['nodes'] !== []) {
					throw new RuntimeException('node not allowed');
				}
			}
		);
		$this->flows->expects($this->once())->method('insert')->willReturnArgument(0);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$this->importer()->importAll(
			[
				['name' => 'forbidden', 'nodes' => [['id' => 'n1']]],
				'not a declaration',
				['nodes' => []],
				['name' => 'fine'],
			],
			'case'
		);

		$this->assertSame(
			[
				'[SchemaFlowImport] Could not import a declared flow on schema "case": node not allowed',
				'[SchemaFlowImport] Could not import a declared flow on schema "case": a declared flow needs a name',
			],
			$warnings
		);
	}
}
