<?php

/**
 * Edges mode on the save path: a definition object's edges are the transitions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\LifecycleActionListener;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Listener\LifecycleValidationListener;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Lifecycle\ContainerLookup;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionExecutor;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionEvaluator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionReporting;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCaller;
use OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCheck;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCA\OpenRegister\Service\Rules\ConditionTracer;
use OCA\OpenRegister\Service\Rules\RuleRunRecorder;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IServerContainer;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * LifecycleValidationListener and LifecycleActionListener with an `edges` lifecycle.
 */
class LifecycleEdgesModeTest extends TestCase {

	private SchemaMapper&MockObject $schemaMapper;

	private LoggerInterface&MockObject $logger;

	private IUserSession&MockObject $userSession;

	private PermissionHandler&MockObject $permission;

	/**
	 * The definitions the store answers.
	 *
	 * @var array<int, ObjectEntity>
	 */
	private array $definitions = [];

	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->permission = $this->createMock(PermissionHandler::class);

		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('case');
		$schema->setConfiguration([
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'edges' => [
					'schema' => 'workflowTemplate',
					'match' => ['caseType' => 'caseType'],
					'where' => ['lifecycleStatus' => 'published'],
					'list' => 'transitions',
					'keys' => ['from' => 'fromStatus', 'to' => 'toStatus', 'authorization' => 'allowedGroups'],
				],
			],
		]);
		$this->schemaMapper->method('find')->willReturn($schema);
	}

	/**
	 * A published template with edges.
	 *
	 * @param array<int, array<string, mixed>> $edges The edges.
	 * @param string                           $uuid  Its uuid.
	 */
	private function addTemplate(array $edges, string $uuid='tpl-1'): void {
		$template = new ObjectEntity();
		$template->setUuid($uuid);
		$template->setObject(['caseType' => 'ct-1', 'lifecycleStatus' => 'published', 'transitions' => json_encode($edges)]);
		$this->definitions[] = $template;
	}

	/**
	 * The edit reader with an edge resolver over the definitions.
	 *
	 * @return LifecycleEditReader
	 */
	private function reader(): LifecycleEditReader {
		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->method('findAll')->willReturnCallback(fn (): array => $this->definitions);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		return new LifecycleEditReader(
			new SchemaReading($this->schemaMapper, $this->logger),
			new LifecycleTransitionResolver(new LifecycleActionContext()),
			new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $this->logger)
		);
	}

	/**
	 * The validation listener.
	 *
	 * @return LifecycleValidationListener
	 */
	private function validationListener(): LifecycleValidationListener {
		$server = $this->createMock(IServerContainer::class);
		$server->method('get')->willThrowException(new RuntimeException('not found'));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p=[]): string => vsprintf($text, $p));
		$dialect = new ConditionDialect(ast: new CalculationEvaluator(placeholders: new PlaceholderResolver(userSession: $this->createMock(IUserSession::class))));

		return new LifecycleValidationListener(
			new LifecycleTransitionAccess($this->reader(), $this->userSession, $this->permission),
			new LifecycleTransitionChecks(
				new LifecycleGuardRegistry(new ContainerLookup($this->createMock(ContainerInterface::class), $server, $this->logger)),
				new LifecycleConditionEvaluator(new LifecycleConditionReporting($l10n, $this->logger), new LifecycleRuleCheck($dialect, new LifecycleRuleCaller($this->userSession, $groups))),
				new ConditionTracer(dialect: $dialect)
			),
			$this->createMock(RuleRunRecorder::class)
		);
	}

	/**
	 * An update of a case from one status to another.
	 *
	 * @param string $from The stored status.
	 * @param string $to   The new status.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function move(string $from, string $to): ObjectUpdatingEvent {
		$make = static function (string $status): ObjectEntity {
			$case = new ObjectEntity();
			$case->setSchema('case');
			$case->setUuid('case-1');
			$case->setRegister('12');
			$case->setObject(['caseType' => 'ct-1', 'status' => $status]);
			return $case;
		};

		return new ObjectUpdatingEvent(newObject: $make($to), oldObject: $make($from));
	}

	/**
	 * A move along a listed edge passes.
	 */
	public function testMoveAlongAnEdgePasses(): void {
		$this->addTemplate(edges: [['id' => 'start', 'fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling']]);
		$event = $this->move(from: 'ontvangen', to: 'in-behandeling');

		$this->validationListener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	/**
	 * A move no edge lists is refused as an undeclared transition.
	 */
	public function testMoveOutsideTheEdgesIsRefused(): void {
		$this->addTemplate(edges: [['id' => 'start', 'fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling']]);
		$event = $this->move(from: 'ontvangen', to: 'afgehandeld');

		$this->validationListener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('lifecycle-invalid-transition', $event->getErrors()['code']);
	}

	/**
	 * Without a definition, or with two, every move is refused.
	 */
	public function testNoOrTwoDefinitionsRefuseEveryMove(): void {
		$event = $this->move(from: 'ontvangen', to: 'in-behandeling');
		$this->validationListener()->handle($event);
		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $event->getErrors()['code']);

		$this->addTemplate(edges: [['fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling']], uuid: 'a');
		$this->addTemplate(edges: [['fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling']], uuid: 'b');
		$event = $this->move(from: 'ontvangen', to: 'in-behandeling');
		$this->validationListener()->handle($event);
		$this->assertSame(LifecycleEdgeResolver::AMBIGUOUS, $event->getErrors()['code']);
	}

	/**
	 * An edge's authorization is the static gate: a caller outside it is refused.
	 */
	public function testEdgeAuthorizationIsEnforced(): void {
		$this->addTemplate(edges: [['id' => 'close', 'fromStatus' => 'in-behandeling', 'toStatus' => 'afgehandeld', 'allowedGroups' => ['behandelaars']]]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('piet');
		$this->userSession->method('getUser')->willReturn($user);
		$this->permission->method('isTransitionAuthorized')->willReturn(false);
		$event = $this->move(from: 'in-behandeling', to: 'afgehandeld');

		$this->validationListener()->handle($event);

		$this->assertSame('lifecycle-transition-unauthorized', $event->getErrors()['code']);
		$this->assertSame('close', $event->getErrors()['action']);
	}

	/**
	 * An edge's actions run on a plain save along it.
	 */
	public function testEdgeActionsRunOnASave(): void {
		$actions = [['action' => 'stamp']];
		$this->addTemplate(edges: [['id' => 'start', 'fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling', 'actions' => $actions]]);
		$executor = $this->createMock(LifecycleActionExecutor::class);
		$executor->expects($this->once())->method('run')->with($actions)->willReturn(['caseType' => 'ct-1', 'status' => 'in-behandeling']);
		$event = $this->move(from: 'ontvangen', to: 'in-behandeling');

		(new LifecycleActionListener($this->reader(), $executor, $this->logger))->handle($event);
	}
}
