<?php

/**
 * The flow table is the only store the engine uses; the `flows` register is a read-only migration source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSaveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeletionSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerDelegation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerNodeCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowEditableFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraphDocument::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTemplateExpressionCheck::class)]
final class FlowTableIsTheOnlyFlowStoreTest extends TestCase {

	/**
	 * The migration path, the only code that may name the `flows` register: the repair step that
	 * copies it into the table, and the listener that runs the same copy after a register write.
	 * Both read the register and write the table; neither writes the register.
	 */
	private const MIGRATION_SOURCE_READERS = [
		'lib/Listener/RegisterFlowWriteThroughListener.php',
		'lib/Repair/MigrateRegisterFlowsToTable.php',
	];

	/**
	 * Code that names the `flows` register: as a register key or named argument, as the slug
	 * constant, or through the migration's constant.
	 */
	private const NAMES_THE_REGISTER = '/[\'"]register[\'"]\s*=>\s*[\'"]flows[\'"]|\bregister:\s*[\'"]flows[\'"]'
		.'|FLOW_REGISTER\s*=\s*[\'"]flows[\'"]|MigrateRegisterFlowsToTable::FLOW_REGISTER/';

	/**
	 * Every service id the container was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	private function service(FlowMapper $mapper): FlowService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);

		$secrets = $this->createMock(FlowWebhookSecrets::class);
		$secrets->method('stamp')->willReturn([]);
		$secrets->method('provision')->willReturn([]);

		$services = [
			TenancyInterface::class => new class {
				public function getActiveOrganisation(): object {
					return new class {
						public function getUuid(): string {
							return 'org-a';
						}
					};
				}
			},
			FlowWebhookSecrets::class => $secrets,
			FlowNodeRightsGuardInterface::class => $this->createMock(FlowNodeRightsGuardInterface::class),
		];

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services): object {
				$this->asked[] = $id;
				if (isset($services[$id]) === false) {
					throw new RuntimeException('not available: '.$id);
				}

				return $services[$id];
			}
		);

		$dispatch = new FlowRunDispatch(
			$this->createMock(FlowRunService::class),
			$this->createMock(FlowRunAdvancer::class),
			new FlowRunAuthorization(access: $access)
		);
		$sweep    = new FlowDeletionSweep(
			$this->createMock(FlowRunMapper::class),
			$this->createMock(FlowRunStepMapper::class),
			$this->createMock(FlowStateMapper::class)
		);

		return new FlowService(
			new FlowDefinitionStore($mapper, $this->createMock(FlowTriggerIndex::class)),
			$dispatch,
			$sweep,
			new FlowServicePlatform($userSession, $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()

	/**
	 * Scenario "A flow persists through the flow table alone": saved and read back through the table,
	 * on a container that holds no register, schema or object service.
	 *
	 * @return void
	 */
	public function testAFlowIsStoredAndReadBackThroughTheTableAlone(): void {
		$stored = null;
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (Flow $flow) use (&$stored): Flow {
				$stored = $flow;
				return $flow;
			}
		);
		$mapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid) use (&$stored): Flow {
				if ($stored === null || $stored->getUuid() !== $uuid) {
					throw new RuntimeException('no flow '.$uuid);
				}

				return $stored;
			}
		);

		$service = $this->service($mapper);
		$saved   = $service->save(data: ['name' => 'Intake', 'nodes' => [], 'edges' => []]);

		$this->assertSame('org-a', $saved->getOrganisation());
		$this->assertSame('anja', $saved->getOwner());
		$this->assertSame($saved, $service->find($saved->getUuid()));
		$this->assertContains(TenancyInterface::class, $this->asked, 'the container recorded nothing, so the check below proves nothing');
		foreach ($this->asked as $id) {
			$class = substr($id, (int) strrpos('\\'.$id, '\\'));
			$this->assertDoesNotMatchRegularExpression('/Register|Schema|Object/', $class, 'the flow store reached '.$id);
		}
	}//end testAFlowIsStoredAndReadBackThroughTheTableAlone()

	/**
	 * Scenario "The engine reads flows only from the flow table": outside the migration path, no class
	 * under lib/ names the `flows` register, so FlowMapper, the scheduler and the bundler cannot read it.
	 *
	 * @return void
	 */
	public function testOnlyTheMigrationPathNamesTheFlowsRegister(): void {
		$naming = $this->filesNamingTheFlowsRegister();

		$this->assertContains('lib/Repair/MigrateRegisterFlowsToTable.php', $naming, 'the scan no longer sees the migration source, so it proves nothing');
		$this->assertSame([], array_values(array_diff($naming, self::MIGRATION_SOURCE_READERS)));
	}//end testOnlyTheMigrationPathNamesTheFlowsRegister()

	/**
	 * The lib/ files whose code (comments left out) names the `flows` register.
	 *
	 * @return array<int, string> Paths relative to the app root, sorted.
	 */
	private function filesNamingTheFlowsRegister(): array {
		$root  = dirname(__DIR__, 4);
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/lib'));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$code = '';
			foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
				if (is_array($token) === true && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) === true) {
					continue;
				}

				if (is_array($token) === true) {
					$code .= $token[1];
					continue;
				}

				$code .= $token;
			}

			if (preg_match(self::NAMES_THE_REGISTER, $code) === 1) {
				$found[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		sort($found);
		return $found;
	}//end filesNamingTheFlowsRegister()
}//end class
