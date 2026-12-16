<?php

/**
 * TransitionEngine with an edges lifecycle: a definition object's edges are the moves.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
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

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleAnnotationValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Available actions and the named move in edges mode, and the schema-save check.
 */
class TransitionEngineEdgesTest extends TestCase {

	private const CASE = '00000000-0000-0000-0000-0000000000bb';

	/**
	 * Dossiq's lifecycle on `case.status`.
	 *
	 * @var array<string, mixed>
	 */
	private const ANNOTATION = [
		'field' => 'status',
		'edges' => [
			'schema' => 'workflowTemplate',
			'match' => ['caseType' => 'caseType'],
			'where' => ['lifecycleStatus' => 'published'],
			'list' => 'transitions',
			'keys' => ['from' => 'fromStatus', 'to' => 'toStatus'],
		],
	];

	/**
	 * An engine over one case and the given definitions.
	 *
	 * @param array<int, ObjectEntity> $definitions What the definition read answers.
	 * @param bool                     $resolver    Whether the engine gets an edge resolver.
	 * @param array<string, mixed>     $annotation  The case schema's lifecycle block.
	 * @param IFactory|null            $l10n        The reader's language source.
	 *
	 * @return TransitionEngine
	 */
	private function engine(array $definitions, bool $resolver=true, array $annotation=self::ANNOTATION, ?IFactory $l10n=null): TransitionEngine {
		$case = new ObjectEntity();
		$case->setUuid(self::CASE);
		$case->setSchema('case');
		$case->setRegister('1');
		$case->setObject(['caseType' => 'ct-1', 'status' => 'ontvangen']);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($case);
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => $annotation]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->method('findAll')->willReturn($definitions);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$edges = null;
		if ($resolver === true) {
			$edges = new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $this->createMock(LoggerInterface::class));
		}

		$permission = $this->createMock(PermissionHandler::class);
		$permission->method('hasPermission')->willReturn(true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default=''): string => $default);

		return new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects($objectService, new \OCA\OpenRegister\Db\SchemaCatalog($this->createMock(RegisterMapper::class), $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class))),
			new \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class), $edges),
			new \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform($this->createMock(IUserSession::class), $appConfig, $this->createMock(LoggerInterface::class), $l10n),
			$permission
		));
	}

	/**
	 * A published template with two edges out of `ontvangen` and one further on.
	 *
	 * @return ObjectEntity
	 */
	private function template(): ObjectEntity {
		$template = new ObjectEntity();
		$template->setUuid('tpl-1');
		$template->setObject([
			'caseType' => 'ct-1',
			'lifecycleStatus' => 'published',
			'transitions' => json_encode([
				['id' => 'start', 'fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling', 'label' => 'Start'],
				['id' => 'weiger', 'fromStatus' => 'ontvangen', 'toStatus' => 'buiten-behandeling'],
				['id' => 'sluit', 'fromStatus' => 'in-behandeling', 'toStatus' => 'afgehandeld'],
			]),
		]);
		return $template;
	}

	/**
	 * Only the edges out of the current status are offered.
	 */
	public function testOnlyTheEdgesOutOfTheCurrentStatusAreOffered(): void {
		$actions = $this->engine(definitions: [$this->template()])->availableActions(self::CASE);

		$this->assertSame(['start', 'weiger'], array_column($actions, 'action'));
		$this->assertSame(['in-behandeling', 'buiten-behandeling'], array_column($actions, 'to'));
	}

	/**
	 * Inputs from `edges.defaults` are published on every edge, and an edge's own inputs win.
	 */
	public function testEdgesCarryTheirInputs(): void {
		$annotation = self::ANNOTATION;
		$annotation['edges']['defaults'] = ['inputs' => [['field' => 'comment', 'required' => false]]];
		$template = $this->template();
		$data = $template->getObject();
		$edges = json_decode($data['transitions'], true);
		$edges[1]['inputs'] = [['field' => 'reason', 'required' => true]];
		$data['transitions'] = json_encode($edges);
		$template->setObject($data);

		$actions = $this->engine(definitions: [$template], annotation: $annotation)->availableActions(self::CASE);

		$this->assertSame(
			[[['field' => 'comment', 'required' => false]], [['field' => 'reason', 'required' => true]]],
			array_column($actions, 'inputs')
		);
	}

	/**
	 * An edge whose label is a per-language map publishes the reader's text, never "Array".
	 *
	 * @return void
	 */
	public function testAPerLanguageEdgeLabelIsPublishedInTheReadersLanguage(): void {
		$template = $this->template();
		$data = $template->getObject();
		$edges = json_decode($data['transitions'], true);
		$edges[0]['label'] = ['en' => 'Start', 'nl' => 'In behandeling nemen'];
		$edges[1]['label'] = ['en' => 'Reject'];
		$data['transitions'] = json_encode($edges);
		$template->setObject($data);
		$l10n = $this->createMock(originalClassName: IFactory::class);
		$l10n->method('findLanguage')->willReturn('nl');

		$actions = $this->engine(definitions: [$template], l10n: $l10n)->availableActions(self::CASE);

		$this->assertSame(expected: ['In behandeling nemen', 'Reject'], actual: array_column(array: $actions, column_key: 'label'));
	}

	/**
	 * Without a definition, or without a resolver, nothing is offered.
	 */
	public function testNoDefinitionOrResolverOffersNothing(): void {
		$this->assertSame([], $this->engine(definitions: [])->availableActions(self::CASE));
		$this->assertSame([], $this->engine(definitions: [$this->template()], resolver: false)->availableActions(self::CASE));
	}

	/**
	 * A named move that is an edge from elsewhere is refused before any write.
	 */
	public function testAnEdgeFromAnotherStatusIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not allowed from current state "ontvangen"');

		$this->engine(definitions: [$this->template()])->transition(self::CASE, 'sluit');
	}

	/**
	 * A named move with no definition is not declared.
	 */
	public function testANamedMoveWithoutDefinitionIsNotDeclared(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is not declared');

		$this->engine(definitions: [])->transition(self::CASE, 'start');
	}

	/**
	 * Schema save accepts an edges lifecycle and refuses a second mode beside it.
	 */
	public function testSchemaSaveAcceptsEdgesAndRefusesASecondMode(): void {
		$validator = new LifecycleAnnotationValidator();
		$schema = ['properties' => ['status' => ['type' => 'string', 'format' => 'uuid']], 'x-openregister-lifecycle' => self::ANNOTATION];

		$this->assertSame([], $validator->validate($schema));

		$schema['x-openregister-lifecycle']['transitions'] = ['go' => ['from' => 'a', 'to' => 'b']];
		$this->assertContains('lifecycle-edges-mode-conflict', array_column($validator->validate($schema), 'code'));
	}
}
