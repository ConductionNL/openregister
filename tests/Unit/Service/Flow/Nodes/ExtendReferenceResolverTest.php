<?php

/**
 * The extend-references resolver: which fields hold references, how a reference becomes an identifier, and the read failure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReads;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceResolver;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceScope;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ExtendReferenceResolverTest extends TestCase {

	/**
	 * The identifiers read, in order.
	 *
	 * @var list<string>
	 */
	private array $read = [];

	/**
	 * What the store holds, by identifier.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $store = [];

	private ExtendReferenceResolver $resolver;

	private IUser $owner;

	protected function setUp(): void {
		$this->owner = $this->createMock(IUser::class);
		$objects     = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('find')->willReturnCallback(
			function ($id) {
				$this->read[] = (string)$id;
				$row          = ($this->store[(string)$id] ?? null);

				if ($row === null) {
					return null;
				}

				$entity = $this->createMock(ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($row);

				return $entity;
			}
		);
		$lookups = $this->createMock(LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(static fn (callable $operation) => $operation());

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));

		$this->resolver = new ExtendReferenceResolver(
			new ExtendReferenceReads($objects, $lookups),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}

	/**
	 * One item with the given json.
	 *
	 * @param array<string, mixed> $json The item's data.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function items(array $json): array {
		return [FlowItems::item(json: $json)];
	}

	/**
	 * Extends the fields of one item and returns its json.
	 *
	 * @param array<string, mixed> $json       The item's data.
	 * @param list<string>         $properties The fields to extend.
	 *
	 * @return array<string, mixed>
	 */
	private function extended(array $json, array $properties): array {
		$out = $this->resolver->extendItems($this->items($json), new ExtendReferenceScope($properties, $this->owner));

		return $out[0][FlowItems::JSON];
	}

	public function testASingleReferenceBecomesTheObject(): void {
		$this->store = ['a1' => ['id' => 'a1', 'name' => 'Alpha']];

		$json = $this->extended(['owner' => 'a1', 'keep' => 'x'], ['owner']);

		$this->assertSame(['id' => 'a1', 'name' => 'Alpha'], $json['owner']);
		$this->assertSame('x', $json['keep']);
	}

	public function testAUrlReferenceReadsItsLastSegmentAndAnIntegerIsAReference(): void {
		$this->store = ['b2' => ['id' => 'b2'], '7' => ['id' => '7']];

		$json = $this->extended(['link' => 'https://example.test/api/objects/b2/', 'num' => 7], ['link', 'num']);

		$this->assertSame(['b2', '7'], $this->read);
		$this->assertSame(['id' => 'b2'], $json['link']);
		$this->assertSame(['id' => '7'], $json['num']);
	}

	public function testAListOfReferencesBecomesAListOfObjectsInOrder(): void {
		$this->store = ['a' => ['id' => 'a'], 'b' => ['id' => 'b']];

		$json = $this->extended(['refs' => ['b', 'a']], ['refs']);

		$this->assertSame([['id' => 'b'], ['id' => 'a']], $json['refs']);
	}

	public function testFieldsThatAreNoReferencesAreLeftAlone(): void {
		$json = [
			'blank'  => '  ',
			'empty'  => [],
			'mixed'  => ['a', ['nested' => 1]],
			'keyed'  => ['k' => 'v'],
			'flag'   => true,
			'absent' => null,
		];

		$this->assertSame($json, $this->extended($json, ['blank', 'empty', 'mixed', 'keyed', 'flag', 'absent', 'missing']));
		$this->assertSame([], $this->read);
	}

	public function testANestedFieldPathIsExtendedInPlace(): void {
		$this->store = ['c3' => ['id' => 'c3']];

		$json = $this->extended(['party' => ['org' => 'c3', 'role' => 'buyer']], ['party.org']);

		$this->assertSame(['org' => ['id' => 'c3'], 'role' => 'buyer'], $json['party']);
	}

	public function testAMissingObjectFailsNamingTheObjectTheFieldAndTheCause(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not read object "gone" in field "owner": Object not found');

		$this->extended(['owner' => 'gone'], ['owner']);
	}

	public function testEachItemKeepsItsSourceIndex(): void {
		$this->store = ['a' => ['id' => 'a']];

		$out = $this->resolver->extendItems($this->items(['r' => 'a']) + [1 => FlowItems::item(json: ['r' => 'a'])], new ExtendReferenceScope(['r'], $this->owner));

		$this->assertCount(2, $out);
		$this->assertSame(['id' => 'a'], $out[0][FlowItems::JSON]['r']);
		$this->assertSame(['id' => 'a'], $out[1][FlowItems::JSON]['r']);
		$this->assertSame(0, $out[0]['pairedItem']['item']);
		$this->assertSame(1, $out[1]['pairedItem']['item']);
	}
}
