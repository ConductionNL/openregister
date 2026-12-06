<?php

/**
 * Finding an object's one lifecycle definition and reading its edges.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * LifecycleEdgeResolver::transitionsFor().
 */
class LifecycleEdgeResolverTest extends TestCase {

	/**
	 * Dossiq's block: the published template of the case's case type and route.
	 *
	 * @var array<string, mixed>
	 */
	private const EDGES = [
		'schema' => 'workflowTemplate',
		'match' => ['caseType' => 'caseType', 'variant' => 'variant'],
		'where' => ['lifecycleStatus' => 'published'],
		'list' => 'transitions',
		'keys' => ['from' => 'fromStatus', 'to' => 'toStatus'],
	];

	/**
	 * An object entity with data.
	 *
	 * @param array<string, mixed> $data The data.
	 * @param string               $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $uuid='u'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('5');
		$entity->setObject($data);
		return $entity;
	}

	/**
	 * A template.
	 *
	 * @param string               $caseType The case type.
	 * @param string               $status   Its lifecycle status.
	 * @param array<int, mixed>    $edges    Its edges.
	 * @param array<string, mixed> $extra    Further data.
	 *
	 * @return ObjectEntity
	 */
	private function template(string $caseType, string $status, array $edges, array $extra=[]): ObjectEntity {
		return $this->entity(
			data: ['caseType' => $caseType, 'lifecycleStatus' => $status, 'transitions' => json_encode($edges)] + $extra,
			uuid: 'tpl-'.$caseType.'-'.$status.'-'.count($extra)
		);
	}

	/**
	 * A resolver over a store that returns the given objects.
	 *
	 * @param array<int, ObjectEntity> $found  What the store returns.
	 * @param LoggerInterface|null     $logger The logger.
	 * @param array<string, mixed>     $seen   Filled with the read's config and flags.
	 *
	 * @return LifecycleEdgeResolver
	 */
	private function resolver(array $found, ?LoggerInterface $logger=null, array &$seen=[]): LifecycleEdgeResolver {
		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->method('findAll')->willReturnCallback(
			function (array $config, bool $_rbac, bool $_multitenancy) use ($found, &$seen): array {
				$seen[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $found;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($store);

		return new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $logger ?? $this->createMock(LoggerInterface::class));
	}

	/**
	 * The one matching definition's edges come back as transitions; the read runs as the system.
	 */
	public function testOneDefinitionGivesItsEdges(): void {
		$seen = [];
		$found = [
			$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'start', 'fromStatus' => 'a', 'toStatus' => 'b']]),
			$this->template(caseType: 'ct-1', status: 'draft', edges: [['id' => 'other', 'fromStatus' => 'a', 'toStatus' => 'c']]),
		];
		$case = $this->entity(data: ['caseType' => 'ct-1', 'status' => 'a']);

		$result = $this->resolver(found: $found, seen: $seen)->transitionsFor(object: $case, edges: self::EDGES);

		$this->assertNull($result['refusal']);
		$this->assertSame(['start' => ['from' => 'a', 'to' => 'b']], $result['transitions']);
		$this->assertSame(['schema' => 'workflowTemplate', 'register' => '5', 'caseType' => 'ct-1', 'lifecycleStatus' => 'published'], $seen[0]['config']['filters']);
		$this->assertFalse($seen[0]['rbac']);
		$this->assertFalse($seen[0]['multitenancy']);
	}

	/**
	 * An empty object value matches an absent definition property, not a set one.
	 */
	public function testEmptyVariantMatchesAbsentVariantOnly(): void {
		$found = [
			$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'plain', 'fromStatus' => 'a', 'toStatus' => 'b']]),
			$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'spoed', 'fromStatus' => 'a', 'toStatus' => 'c']], extra: ['variant' => 'spoed']),
		];

		$plain = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1']), edges: self::EDGES);
		$spoed = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1', 'variant' => 'spoed']), edges: self::EDGES);

		$this->assertSame(['plain'], array_keys($plain['transitions']));
		$this->assertSame(['spoed'], array_keys($spoed['transitions']));
	}

	/**
	 * `matchIfEmpty` reads an empty object value as the named default route, and a set value as itself.
	 */
	public function testMatchIfEmptyReadsAnEmptyValueAsTheDefault(): void {
		$found = [
			$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'plain', 'fromStatus' => 'a', 'toStatus' => 'b']], extra: ['variant' => 'standaard']),
			$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'spoed', 'fromStatus' => 'a', 'toStatus' => 'c']], extra: ['variant' => 'spoed']),
		];
		$edges = self::EDGES + ['matchIfEmpty' => ['variant' => 'standaard']];

		$plain = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1', 'variant' => '']), edges: $edges);
		$spoed = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1', 'variant' => 'spoed']), edges: $edges);
		$without = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1']), edges: self::EDGES);

		$this->assertSame(['plain'], array_keys($plain['transitions']));
		$this->assertSame(['spoed'], array_keys($spoed['transitions']));
		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $without['refusal']);
	}

	/**
	 * No definition, or two, refuse and offer nothing.
	 */
	public function testNoOrTwoDefinitionsFailClosed(): void {
		$case = $this->entity(data: ['caseType' => 'ct-1']);
		$one = $this->template(caseType: 'ct-1', status: 'published', edges: [['fromStatus' => 'a', 'toStatus' => 'b']]);
		$two = $this->template(caseType: 'ct-1', status: 'published', edges: [['fromStatus' => 'a', 'toStatus' => 'c']], extra: ['note' => 'copy']);

		$this->assertSame(['transitions' => [], 'refusal' => LifecycleEdgeResolver::NO_DEFINITION], $this->resolver(found: [])->transitionsFor(object: $case, edges: self::EDGES));
		$this->assertSame(['transitions' => [], 'refusal' => LifecycleEdgeResolver::AMBIGUOUS], $this->resolver(found: [$one, $two])->transitionsFor(object: $case, edges: self::EDGES));
	}

	/**
	 * A list with no usable edge counts as no definition, and the skipped edges are logged.
	 */
	public function testListWithoutUsableEdgeFailsClosedAndLogs(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('skipped'),
			$this->callback(fn (array $context): bool => $context['positions'] === '0')
		);
		$found = [$this->template(caseType: 'ct-1', status: 'published', edges: [['fromStatus' => 'a']])];

		$result = $this->resolver(found: $found, logger: $logger)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1']), edges: self::EDGES);

		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $result['refusal']);
	}

	/**
	 * A second object of the same case type reuses the first read.
	 */
	public function testSameDefinitionIsReadOncePerRequest(): void {
		$seen = [];
		$found = [$this->template(caseType: 'ct-1', status: 'published', edges: [['fromStatus' => 'a', 'toStatus' => 'b']])];
		$resolver = $this->resolver(found: $found, seen: $seen);

		$resolver->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1'], uuid: 'c1'), edges: self::EDGES);
		$resolver->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1'], uuid: 'c2'), edges: self::EDGES);

		$this->assertCount(1, $seen);
	}

	/**
	 * A pinned object reads the pinned definition, even when another one matches.
	 */
	public function testPinnedDefinitionWinsOverMatch(): void {
		$seen = [];
		$v3 = $this->entity(data: ['caseType' => 'ct-1', 'isActive' => false, 'transitions' => json_encode([['id' => 'old', 'fromStatus' => 'a', 'toStatus' => 'b']])], uuid: 'tpl-v3');
		$v4 = $this->entity(data: ['caseType' => 'ct-1', 'isActive' => true, 'transitions' => json_encode([['id' => 'new', 'fromStatus' => 'a', 'toStatus' => 'c']])], uuid: 'tpl-v4');
		$edges = self::EDGES + ['pin' => 'workflowTemplate'];
		$case = $this->entity(data: ['caseType' => 'ct-1', 'workflowTemplate' => 'tpl-v3']);

		$result = $this->resolver(found: [$v3, $v4], seen: $seen)->transitionsFor(object: $case, edges: $edges);

		$this->assertNull($result['refusal']);
		$this->assertSame(['old'], array_keys($result['transitions']));
		$this->assertSame(['tpl-v3'], $seen[0]['config']['ids']);
		$this->assertSame(['schema' => 'workflowTemplate', 'register' => '5'], $seen[0]['config']['filters']);
	}

	/**
	 * A pin that names nothing readable refuses; it never falls back to match.
	 */
	public function testUnreadablePinFailsClosed(): void {
		$v4 = $this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'new', 'fromStatus' => 'a', 'toStatus' => 'c']]);
		$edges = self::EDGES + ['pin' => 'workflowTemplate'];
		$case = $this->entity(data: ['caseType' => 'ct-1', 'workflowTemplate' => 'tpl-gone']);

		$result = $this->resolver(found: [$v4])->transitionsFor(object: $case, edges: $edges);

		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $result['refusal']);
		$this->assertSame([], $result['transitions']);
	}

	/**
	 * An object without a pin value resolves through match, as before.
	 */
	public function testEmptyPinFallsBackToMatch(): void {
		$found = [$this->template(caseType: 'ct-1', status: 'published', edges: [['id' => 'start', 'fromStatus' => 'a', 'toStatus' => 'b']])];
		$edges = self::EDGES + ['pin' => 'workflowTemplate'];

		$result = $this->resolver(found: $found)->transitionsFor(object: $this->entity(data: ['caseType' => 'ct-1', 'workflowTemplate' => '']), edges: $edges);

		$this->assertSame(['start'], array_keys($result['transitions']));
	}
}
