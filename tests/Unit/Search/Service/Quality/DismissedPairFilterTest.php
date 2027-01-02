<?php

/**
 * DismissedPairFilter: the pair fingerprint, and a dismissed pair stays hidden only while its fingerprint holds.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Quality\DedupConfig;
use OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairFilter;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\PayloadComparator;
use OCA\OpenRegister\Search\Service\Quality\SimilarityCalculator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for DismissedPairFilter.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-reviewed-pair-is-recorded-as-not-a-duplicate-and-stops-being-offered-req-dmd-003
 */
class DismissedPairFilterTest extends TestCase {
	/**
	 * The rules every test compares on.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const RULES = [['field' => 'name', 'method' => 'normalized']];

	/**
	 * The dismissal store.
	 *
	 * @var DismissedPairStore&MockObject
	 */
	private DismissedPairStore $dismissals;

	/**
	 * The filter under test.
	 *
	 * @var DismissedPairFilter
	 */
	private DismissedPairFilter $filter;

	/**
	 * Build the filter over a real resolver and comparator.
	 *
	 * The schema lookup throws, so the resolver falls back to the raw register
	 * and schema references as scope slugs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolvePair')->willThrowException(new RuntimeException('not found'));
		$this->dismissals = $this->createMock(DismissedPairStore::class);
		$this->filter = new DismissedPairFilter(
			ruleResolver: new DedupRuleResolver(scopedSchemaResolver: $lookup),
			comparator: new PayloadComparator(similarity: new SimilarityCalculator()),
			dismissals: $this->dismissals
		);
	}//end setUp()

	/**
	 * A run over two objects, aaa and bbb, with the given names.
	 *
	 * @param string $nameA The name of aaa.
	 * @param string $nameB The name of bbb.
	 *
	 * @return DedupRun
	 */
	private function runOverTwo(string $nameA, string $nameB): DedupRun {
		$objects = [];
		foreach (['aaa' => $nameA, 'bbb' => $nameB] as $uuid => $name) {
			$object = new ObjectEntity();
			$object->setUuid($uuid);
			$object->setObject(['name' => $name]);
			$objects[] = $object;
		}

		return (new DedupRun(register: 'reg', schema: 'person'))
			->withConfig(config: new DedupConfig(rules: self::RULES, blockingKeys: [], cutOff: 0.5))
			->withObjects(objects: $objects);
	}//end runOverTwo()

	/**
	 * The fingerprint does not depend on which payload comes first.
	 *
	 * @return void
	 */
	public function testFingerprintIsOrderIndependent(): void {
		$first = $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Bob']], rules: self::RULES);
		$second = $this->filter->fingerprint(payloads: [['name' => 'Bob'], ['name' => 'Ann']], rules: self::RULES);

		$this->assertSame(64, strlen($first));
		$this->assertSame($first, $second);
		$this->assertNotSame($first, $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Cid']], rules: self::RULES));
	}//end testFingerprintIsOrderIndependent()

	/**
	 * Rules that do not survive sanitising give no fingerprint.
	 *
	 * @return void
	 */
	public function testFingerprintIsEmptyWithoutUsableRules(): void {
		$this->assertSame('', $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Bob']], rules: [['field' => 'name']]));
	}//end testFingerprintIsEmptyWithoutUsableRules()

	/**
	 * No pairs means the store is never asked.
	 *
	 * @return void
	 */
	public function testNoPairsLooksNothingUp(): void {
		$this->dismissals->expects($this->never())->method('activeFor');

		$this->assertSame([], $this->filter->withoutDismissed(pairs: [], run: $this->runOverTwo(nameA: 'Ann', nameB: 'Ann')));
	}//end testNoPairsLooksNothingUp()

	/**
	 * A pair dismissed with its current fingerprint is dropped; the store is asked for the run's scope.
	 *
	 * @return void
	 */
	public function testPairDismissedWithCurrentFingerprintIsDropped(): void {
		$print = $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Ann']], rules: self::RULES);
		$this->dismissals->expects($this->once())->method('activeFor')
			->with('reg', 'person')
			->willReturn([DismissedPairStore::key(first: 'aaa', second: 'bbb') => ['fingerprint' => $print]]);

		$pairs = [['objectA' => 'aaa', 'objectB' => 'bbb', 'score' => 1.0]];

		$this->assertSame([], $this->filter->withoutDismissed(pairs: $pairs, run: $this->runOverTwo(nameA: 'Ann', nameB: 'Ann')));
	}//end testPairDismissedWithCurrentFingerprintIsDropped()

	/**
	 * A pair whose values moved since it was dismissed is offered again.
	 *
	 * @return void
	 */
	public function testPairWithStaleDismissalIsOfferedAgain(): void {
		$stale = $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Anne']], rules: self::RULES);
		$this->dismissals->method('activeFor')
			->willReturn([DismissedPairStore::key(first: 'aaa', second: 'bbb') => ['fingerprint' => $stale]]);

		$pairs = [['objectA' => 'aaa', 'objectB' => 'bbb', 'score' => 1.0]];

		$this->assertSame($pairs, $this->filter->withoutDismissed(pairs: $pairs, run: $this->runOverTwo(nameA: 'Ann', nameB: 'Ann')));
	}//end testPairWithStaleDismissalIsOfferedAgain()

	/**
	 * Only the dismissed pair is dropped; the others keep their order, re-indexed.
	 *
	 * @return void
	 */
	public function testOnlyTheDismissedPairIsDropped(): void {
		$print = $this->filter->fingerprint(payloads: [['name' => 'Ann'], ['name' => 'Ann']], rules: self::RULES);
		$this->dismissals->method('activeFor')
			->willReturn([DismissedPairStore::key(first: 'bbb', second: 'aaa') => ['fingerprint' => $print]]);

		$kept = ['objectA' => 'ccc', 'objectB' => 'ddd', 'score' => 0.9];
		$pairs = [['objectA' => 'aaa', 'objectB' => 'bbb', 'score' => 1.0], $kept];

		$this->assertSame([$kept], $this->filter->withoutDismissed(pairs: $pairs, run: $this->runOverTwo(nameA: 'Ann', nameB: 'Ann')));
	}//end testOnlyTheDismissedPairIsDropped()
}//end class
