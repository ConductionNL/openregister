<?php

/**
 * How many party entries of a record name the data subject.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Needles are the trimmed, lower-cased subject and matched values; only party lists are counted.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter::class)]
final class SubjectPartyCounterTest extends TestCase {

	/**
	 * The counter under test.
	 *
	 * @var SubjectPartyCounter
	 */
	private SubjectPartyCounter $counter;

	/**
	 * Build the counter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->counter = new SubjectPartyCounter();
	}//end setUp()

	/**
	 * The subject and every matched value become trimmed, lower-cased, unique needles.
	 *
	 * @return void
	 */
	public function testNeedlesAreNormalisedAndUnique(): void {
		$needles = $this->counter->needles(
			subjectId: ' BSN-123 ',
			matched: [['value' => 'bsn-123'], ['value' => ' Jan@Example.NL'], ['value' => ''], ['field' => 'no value'], ['value' => 42]]
		);

		$this->assertSame(['bsn-123', 'jan@example.nl', '42'], $needles);
	}//end testNeedlesAreNormalisedAndUnique()

	/**
	 * A blank subject adds no needle.
	 *
	 * @return void
	 */
	public function testABlankSubjectAddsNoNeedle(): void {
		$this->assertSame([], $this->counter->needles(subjectId: '   ', matched: []));
	}//end testABlankSubjectAddsNoNeedle()

	/**
	 * Without needles nothing is counted, even a list full of parties.
	 *
	 * @return void
	 */
	public function testNoNeedlesCountsNothing(): void {
		$this->assertSame(0, $this->counter->count(payload: ['rollen' => [['bsn' => 'x']]], needles: []));
	}//end testNoNeedlesCountsNothing()

	/**
	 * Each party in a party list that names a needle counts once, however often it names it.
	 *
	 * @return void
	 */
	public function testEachMentioningPartyCountsOnce(): void {
		$payload = [
			'rollen' => [
				['bsn' => 'BSN-123', 'email' => 'bsn-123'],
				['bsn' => 'other'],
				['contact' => ['email' => 'jan@example.nl']],
				'not a party',
			],
		];

		$this->assertSame(2, $this->counter->count(payload: $payload, needles: ['bsn-123', 'jan@example.nl']));
	}//end testEachMentioningPartyCountsOnce()

	/**
	 * All four party-list keys count, also when nested deeper in the record.
	 *
	 * @return void
	 */
	public function testEveryPartyListKeyCountsAtAnyDepth(): void {
		$payload = [
			'roles'   => [['id' => 'p1']],
			'parties' => [['id' => 'p1']],
			'case'    => ['betrokkenen' => [['id' => 'p1'], ['id' => 'p2']]],
			'rollen'  => [['id' => 'P1']],
		];

		$this->assertSame(4, $this->counter->count(payload: $payload, needles: ['p1']));
	}//end testEveryPartyListKeyCountsAtAnyDepth()

	/**
	 * A needle outside any party list, or a key in another case, does not count.
	 *
	 * @return void
	 */
	public function testMentionsOutsidePartyListsDoNotCount(): void {
		$payload = [
			'owner'  => 'p1',
			'people' => [['id' => 'p1']],
			'Rollen' => [['id' => 'p1']],
		];

		$this->assertSame(0, $this->counter->count(payload: $payload, needles: ['p1']));
	}//end testMentionsOutsidePartyListsDoNotCount()

	/**
	 * A partial match is no match: the value must equal the needle.
	 *
	 * @return void
	 */
	public function testAPartialValueIsNoMatch(): void {
		$this->assertSame(0, $this->counter->count(payload: ['rollen' => [['id' => 'p10']]], needles: ['p1']));
	}//end testAPartialValueIsNoMatch()
}//end class
