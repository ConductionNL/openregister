<?php

/**
 * Golden test of a shared flow's export and import
 *
 * Pins what FlowShareableConfigType bundles from stored flows and what it stores
 * from a bundle: the portable fields, the skipped unreadable flow, the stored
 * row of an import (disabled, owned by the installer, app openregister), the
 * order of the authoring check, the ownership read and the insert, and both
 * refusals. It was recorded before the type moved onto the Processes
 * FlowDefinitionsInterface, and the fixture is unchanged by that move: the
 * type now runs over the real FlowDefinitions on the same mocks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config\Types
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Service\Config\Types\FlowShareableConfigType;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Service\Flow\FlowCaller;
use OCA\OpenRegister\Service\Flow\FlowDefinitionVersions;
use OCA\OpenRegister\Service\Flow\FlowDefinitions;
use OCA\OpenRegister\Service\Flow\FlowNewOwnership;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(\OCA\OpenRegister\Service\Config\Types\FlowShareableConfigType::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionVersions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNewOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowShareableConfigTypeGoldenTest extends TestCase {
	private const FIXTURE = __DIR__.'/fixtures/flow-shareable-config-golden.json';

	/**
	 * What the type did, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $calls = [];

	public function testExportAndImportMatchGolden(): void {
		$actual = ['export' => $this->export(), 'import' => $this->import(), 'refusals' => $this->refusals()];

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $part => $outcome) {
			$this->assertSame($outcome, json_decode((string) json_encode($actual[$part]), true), $part);
		}
	}

	/**
	 * The type over a recording store, a flow service that finds flow-1 only and refuses a send-email step, and a
	 * caller with this ownership.
	 *
	 * @param array{owner: string|null, organisation: string|null} $ownership The caller's ownership.
	 */
	private function type(array $ownership = ['owner' => 'installer', 'organisation' => 'org-here']): FlowShareableConfigType {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Flow $flow): Flow {
			$this->calls[] = ['insert' => $this->row(flow: $flow)];
			return $flow;
		});
		$flows = $this->createMock(FlowService::class);
		$flows->method('find')->willReturnCallback(function (string $uuid): Flow {
			$this->calls[] = 'find '.$uuid;
			if ($uuid !== 'flow-1') {
				throw new DoesNotExistException('No such flow');
			}

			return self::stored();
		});
		$flows->method('assertCallerMayAuthor')->willReturnCallback(function (array $document): void {
			$this->calls[] = ['author' => $document];
			foreach ($document['nodes'] as $node) {
				if (($node['type'] ?? '') === 'openregister.send-email') {
					throw new FlowNodeRightRefused(nodeType: 'openregister.send-email', step: (string) $node['id'], right: 'flow.node.send-email');
				}
			}
		});
		$caller = $this->createMock(FlowCaller::class);
		$caller->method('ownership')->willReturnCallback(function () use ($ownership): array {
			$this->calls[] = 'ownership';
			return $ownership;
		});

		$definitions = new FlowDefinitions(
			mapper: $mapper,
			flows: $flows,
			versions: new FlowDefinitionVersions(service: $this->createMock(FlowVersionServiceInterface::class), published: $this->createMock(FlowVersionMapperInterface::class)),
			owners: new FlowNewOwnership(
				caller: $caller,
				active: $this->createMock(ActiveOrganisationReaderInterface::class),
				defaults: $this->createMock(DefaultOrganisationInterface::class)
			)
		);

		return new FlowShareableConfigType(definitions: $definitions);
	}

	private static function stored(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setApp('openregister');
		$flow->setOwner('admin');
		$flow->setOrganisation('org-x');
		$flow->setName('Intake');
		$flow->setDescription('Routes a new case');
		$flow->setTrigger('object.created');
		$flow->setTriggerRegister('cases');
		$flow->setTriggerSchema('case');
		$flow->setCron('0 * * * *');
		$flow->setEnabled(true);
		$flow->setNodes([['id' => 'a', 'type' => 'openregister.user-task']]);
		$flow->setEdges([['id' => 'e1', 'from' => 'a', 'to' => 'b']]);
		$flow->setLimits(['maxRuns' => 5]);
		$flow->setAnnotations(['note' => 'instance only']);
		$flow->setExecutionMode('sync');

		return $flow;
	}

	/**
	 * A stored row without its minted uuid and its moments, which are checked for shape only.
	 */
	private function row(Flow $flow): array {
		$row = $flow->jsonSerialize();
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $row['uuid']);
		$this->assertNotNull($flow->getCreated());
		$this->assertNotNull($flow->getUpdated());
		$row['uuid'] = '<v4>';
		$row['id']   = ($row['id'] === $flow->getUuid()) ? '<the uuid>' : $row['id'];
		unset($row['created'], $row['updated']);

		return $row;
	}

	private function export(): array {
		$this->calls = [];
		$bundle      = $this->type()->serialise(['flowIds' => ['flow-1', 'gone']]);

		return ['bundle' => $bundle, 'calls' => $this->calls];
	}

	private function import(): array {
		$this->calls = [];
		$bundle      = [
			'type'  => 'openregister.flows',
			'flows' => [
				['name' => 'Imported', 'description' => 'd', 'enabled' => true, 'trigger' => 'manual', 'triggerRegister' => 'r', 'triggerSchema' => 's',
					'cron' => null, 'nodes' => [['id' => 'n1', 'type' => 'openregister.user-task']], 'edges' => [], 'limits' => ['maxRuns' => 2],
					'owner' => 'sender', 'organisation' => 'their-org', 'uuid' => 'their-uuid', 'annotations' => ['x' => 1]],
				'not a flow',
				[],
			],
		];
		$result      = $this->type()->deserialise($bundle);
		$installed   = array_map(static fn (string $uuid): bool => preg_match('/^[0-9a-f-]{36}$/', $uuid) === 1, $result['installed']);

		return ['installedAreUuids' => $installed, 'calls' => $this->calls];
	}

	private function refusals(): array {
		$outcomes = [];
		$cases    = [
			'nobody installs'    => [['owner' => null, 'organisation' => 'org-here'], [['name' => 'A', 'nodes' => []]]],
			'no organisation'    => [['owner' => 'installer', 'organisation' => null], [['name' => 'A', 'nodes' => []]]],
			'a step not allowed' => [['owner' => 'installer', 'organisation' => 'org-here'], [['name' => 'Relay', 'nodes' => [['id' => 'mail', 'type' => 'openregister.send-email']]]]],
		];
		foreach ($cases as $name => $case) {
			$this->calls = [];
			try {
				$this->type(ownership: $case[0])->deserialise(['flows' => $case[1]]);
				$error = null;
			} catch (Throwable $e) {
				$error = [get_class($e), $e->getMessage()];
			}

			$outcomes[$name] = ['error' => $error, 'calls' => $this->calls];
		}

		return $outcomes;
	}
}
