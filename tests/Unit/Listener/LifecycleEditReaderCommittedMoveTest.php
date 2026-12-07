<?php

/**
 * LifecycleEditReader::committedMoveOf called directly: the declared move a committed plain save made, or none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use OCA\OpenRegister\Service\Lifecycle\StateMove;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The move announcer reads a committed save through committedMoveOf; these call it without the listener.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleEditReaderCommittedMoveTest extends TestCase {
	private const TRANSITIONS = [
		'submit' => ['from' => 'draft', 'to' => 'submitted'],
	];

	/** @var list<array{transitions: array<array-key, mixed>, move: StateMove}> */
	private array $resolved = [];

	private bool $names = false;

	private bool $writesDeclared = false;

	private function object(?array $data, string $schema = '7'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema($schema);
		$object->setObject($data);
		return $object;
	}

	/**
	 * @param array<string, mixed>|null $configuration
	 */
	private function reader(?array $configuration, int $finds = -1): LifecycleEditReader {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($finds < 0 ? $this->any() : $this->exactly($finds))->method('find')->willReturn($schema);

		$resolver = $this->createMock(LifecycleTransitionResolverInterface::class);
		$resolver->method('namesTransition')->willReturnCallback(fn (string $uuid): bool => $this->names);
		$resolver->method('writesDeclaredState')->willReturnCallback(fn (string $uuid): bool => $this->writesDeclared);
		$resolver->method('resolve')->willReturnCallback(function (array $transitions, StateMove $move): ?array {
			$this->resolved[] = ['transitions' => $transitions, 'move' => $move];
			foreach ($transitions as $action => $spec) {
				if (($spec['from'] ?? null) === $move->from && ($spec['to'] ?? null) === $move->to) {
					return [(string)$action, $spec];
				}
			}

			return null;
		});

		return new LifecycleEditReader(new SchemaReading($mapper, new NullLogger()), $resolver);
	}

	private function lifecycle(array $transitions = self::TRANSITIONS): array {
		return ['x-openregister-lifecycle' => ['field' => 'status', 'transitions' => $transitions]];
	}

	public function testADeclaredMoveIsNamedWithItsActionFromAndTo(): void {
		$move = $this->reader($this->lifecycle())->committedMoveOf(
			$this->object(['status' => 'submitted']),
			$this->object(['status' => 'draft'])
		);

		$this->assertNotNull($move);
		$this->assertSame(['submit', 'draft', 'submitted'], [$move->action, $move->from, $move->to]);
		$this->assertCount(1, $this->resolved);
		$this->assertSame(self::TRANSITIONS, $this->resolved[0]['transitions']);
		$this->assertSame('obj-1', $this->resolved[0]['move']->uuid);
	}

	public function testTheFieldMayBeNamedPropertyInsteadOfField(): void {
		$move = $this->reader(['x-openregister-lifecycle' => ['property' => 'phase', 'transitions' => self::TRANSITIONS]])
			->committedMoveOf($this->object(['phase' => 'submitted']), $this->object(['phase' => 'draft']));

		$this->assertSame('submit', $move?->action);
	}

	public function testAMoveNoTransitionDeclaresIsNone(): void {
		$move = $this->reader($this->lifecycle())->committedMoveOf(
			$this->object(['status' => 'closed']),
			$this->object(['status' => 'draft'])
		);

		$this->assertNull($move);
		$this->assertCount(1, $this->resolved);
	}

	public function testAFirstSaveWithoutAStoredObjectReadsNoSchema(): void {
		$this->assertNull($this->reader($this->lifecycle(), 0)->committedMoveOf($this->object(['status' => 'submitted']), null));
		$this->assertSame([], $this->resolved);
	}

	public function testTheEnginesNamedMoveIsNotAnnouncedTwice(): void {
		$this->names = true;

		$this->assertNull($this->reader($this->lifecycle())->committedMoveOf(
			$this->object(['status' => 'submitted']),
			$this->object(['status' => 'draft'])
		));
		$this->assertSame([], $this->resolved);
	}

	public function testTheSystemWritingDeclaredStateIsNoMove(): void {
		$this->writesDeclared = true;

		$this->assertNull($this->reader($this->lifecycle())->committedMoveOf(
			$this->object(['status' => 'submitted']),
			$this->object(['status' => 'draft'])
		));
		$this->assertSame([], $this->resolved);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: array<string, mixed>|null}>
	 */
	public static function noStateChange(): array {
		return [
			'same value'             => [['status' => 'draft'], ['status' => 'draft']],
			'target empty string'    => [['status' => ''], ['status' => 'draft']],
			'target not a string'    => [['status' => 3], ['status' => 'draft']],
			'target missing'         => [['other' => 'x'], ['status' => 'draft']],
			'stored value missing'   => [['status' => 'submitted'], []],
			'stored value not text'  => [['status' => 'submitted'], ['status' => null]],
			'stored object null'     => [['status' => 'submitted'], null],
			'saved object null'      => [null, ['status' => 'draft']],
		];
	}

	/**
	 * @param array<string, mixed>|null $saved
	 * @param array<string, mixed>|null $stored
	 */
	#[DataProvider('noStateChange')]
	public function testASaveThatDoesNotChangeTheFieldToTextIsNoMove(?array $saved, ?array $stored): void {
		$this->assertNull($this->reader($this->lifecycle())->committedMoveOf($this->object($saved), $this->object($stored)));
		$this->assertSame([], $this->resolved);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function nothingToJudge(): array {
		return [
			'no configuration'           => [null],
			'no lifecycle block'         => [['other' => true]],
			'lifecycle block not a list' => [['x-openregister-lifecycle' => 'status']],
			'no transitions'             => [['x-openregister-lifecycle' => ['field' => 'status']]],
			'empty transitions'          => [['x-openregister-lifecycle' => ['field' => 'status', 'transitions' => []]]],
			'transitions not a list'     => [['x-openregister-lifecycle' => ['field' => 'status', 'transitions' => 'submit']]],
		];
	}

	/**
	 * @param array<string, mixed>|null $configuration
	 */
	#[DataProvider('nothingToJudge')]
	public function testASchemaWithoutDeclaredTransitionsHasNoMove(?array $configuration): void {
		$this->assertNull($this->reader($configuration)->committedMoveOf(
			$this->object(['status' => 'submitted']),
			$this->object(['status' => 'draft'])
		));
		$this->assertSame([], $this->resolved);
	}

	public function testAnObjectWithoutSchemaHasNoMove(): void {
		$this->assertNull($this->reader($this->lifecycle(), 0)->committedMoveOf(
			$this->object(['status' => 'submitted'], ''),
			$this->object(['status' => 'draft'], '')
		));
	}

	public function testAnEdgesLifecycleWithoutAResolverRefusesAndAnnouncesNothing(): void {
		$move = $this->reader(['x-openregister-lifecycle' => ['field' => 'status', 'edges' => ['definition' => 'caseType']]])
			->committedMoveOf($this->object(['status' => 'submitted']), $this->object(['status' => 'draft']));

		$this->assertNull($move);
		$this->assertSame([], $this->resolved);
	}
}
