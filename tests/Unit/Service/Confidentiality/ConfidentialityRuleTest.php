<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReader;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The read rule a confidentiality block derives: clearance or release.
 */
#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReader::class)]
final class ConfidentialityRuleTest extends TestCase {

	private const PROPERTIES = [
		'confidentialityTier' => ['type' => 'string'],
		'confidentialityGround' => ['type' => 'string'],
		'confidentialityReleaseUntil' => ['type' => 'string', 'format' => 'date-time'],
	];

	private const BESLUIT = [
		'tiers' => ['public', 'confidential'],
		'tierProperty' => 'confidentialityTier',
		'groundProperty' => 'confidentialityGround',
		'releaseAtProperty' => 'confidentialityReleaseUntil',
		'clearance' => ['confidential' => 'raadsleden'],
	];

	/**
	 * A reader holding these groups, reading at the fixed test moment.
	 *
	 * @param array<int, string> $groups The reader's groups.
	 *
	 * @return ConfidentialityReader
	 */
	private static function reader(array $groups): ConfidentialityReader {
		return new ConfidentialityReader(groups: $groups, now: self::now());
	}//end reader()

	/**
	 * The current moment the tests read against.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-06-01T12:00:00+00:00');
	}

	/**
	 * The rule of the besluit block, with entries replaced.
	 *
	 * @param array<string, mixed> $change Entries to set.
	 *
	 * @return ConfidentialityRule
	 */
	private static function rule(array $change=[]): ConfidentialityRule {
		return ConfidentialityRule::fromBlock(block: array_merge(self::BESLUIT, $change), properties: self::PROPERTIES);
	}

	public function testReadIsDeniedBelowClearanceAndAllowedWithIt(): void {
		$besluit = ['confidentialityTier' => 'confidential'];
		$this->assertFalse(self::rule()->admits($besluit, self::reader(groups: ['staff'])), 'pieter, outside raadsleden');
		$this->assertTrue(self::rule()->admits($besluit, self::reader(groups: ['staff', 'raadsleden'])), 'jan, in raadsleden');
		$this->assertTrue(self::rule()->admits(['confidentialityTier' => 'public'], self::reader(groups: [])), 'the first tier needs no group');
	}

	public function testAPassedReleaseAdmitsEveryoneAndAFutureOneDoesNot(): void {
		$released = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2026-01-01T00:00:00+00:00'];
		$embargoed = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2027-01-01T00:00:00+00:00'];
		$this->assertTrue(self::rule()->admits($released, self::reader(groups: [])));
		$this->assertFalse(self::rule()->admits($embargoed, self::reader(groups: [])));
		$undated = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => 'not a date'];
		$this->assertFalse(self::rule()->admits($undated, self::reader(groups: [])));
		$atRelease = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2026-06-01T12:00:00+00:00'];
		$this->assertTrue(self::rule()->admits($atRelease, self::reader(groups: [])), 'the release moment itself');
	}

	public function testATierWithoutClearanceInheritsTheNextLessRestrictiveOne(): void {
		$rule = ConfidentialityRule::fromBlock(
			block: ['tiers' => ['public', 'internal', 'confidential', 'secret'], 'tierProperty' => 'confidentialityTier', 'clearance' => ['confidential' => 'raadsleden']],
			properties: self::PROPERTIES
		);
		$this->assertNull($rule->requiredGroup('public'));
		$this->assertNull($rule->requiredGroup('internal'));
		$this->assertSame('raadsleden', $rule->requiredGroup('confidential'));
		$this->assertSame('raadsleden', $rule->requiredGroup('secret'));
		$this->assertTrue($rule->admits(['confidentialityTier' => 'internal'], self::reader(groups: [])));
		$this->assertFalse($rule->admits(['confidentialityTier' => 'secret'], self::reader(groups: ['college'])));
	}

	public function testAnUnsetOrUnknownTierCountsAsTheLeastRestrictive(): void {
		$this->assertTrue(self::rule()->admits([], self::reader(groups: [])));
		$this->assertTrue(self::rule()->admits(['confidentialityTier' => ''], self::reader(groups: [])));
		$this->assertTrue(self::rule()->admits(['confidentialityTier' => 'geheim'], self::reader(groups: [])));
		$this->assertNull(self::rule()->requiredGroup('geheim'));
	}

	public function testAFaultyBlockFailsClosed(): void {
		$rule = self::rule(['clearance' => ['secret' => 'college']]);
		$this->assertTrue($rule->failsClosed());
		$this->assertSame(['clearance names tier "secret", which is not one of tiers'], $rule->errors());
		$this->assertFalse($rule->admits(['confidentialityTier' => 'public'], self::reader(groups: ['college', 'raadsleden'])), 'a tier is hidden');
		$released = ['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2020-01-01T00:00:00+00:00'];
		$this->assertFalse($rule->admits($released, self::reader(groups: [])), 'a release does not open it');
		$this->assertTrue($rule->admits([], self::reader(groups: [])), 'an object without a tier stays readable');
		$this->assertSame(
			[
				['group' => 'public', 'match' => ['confidentialityTier' => ['$exists' => false]]],
				['group' => 'public', 'match' => ['confidentialityTier' => ['$eq' => '']]],
			],
			$rule->readRules()
		);
	}

	public function testABlockWithoutAUsableTierPropertyHidesEverything(): void {
		$rule = ConfidentialityRule::fromBlock(block: ['tiers' => ['public']], properties: self::PROPERTIES);
		$this->assertTrue($rule->failsClosed());
		$this->assertFalse($rule->admits([], self::reader(groups: ['admin'])));
		$this->assertSame([], $rule->readRules());
	}

	public function testTheReadRulesTakeTheAuthoredShapeAndUseNow(): void {
		$this->assertFalse(self::rule()->failsClosed());
		$this->assertSame(
			[
				['group' => 'public', 'match' => ['confidentialityTier' => ['$exists' => false]]],
				['group' => 'public', 'match' => ['confidentialityTier' => ['$nin' => ['public', 'confidential']]]],
				['group' => 'public', 'match' => ['confidentialityTier' => ['$in' => ['public']]]],
				['group' => 'raadsleden', 'match' => ['confidentialityTier' => ['$in' => ['confidential']]]],
				['group' => 'public', 'match' => ['confidentialityReleaseUntil' => ['$lte' => '$now']]],
			],
			self::rule()->readRules()
		);
	}

	public function testOneGroupClearingSeveralTiersGetsOneRule(): void {
		$rule = ConfidentialityRule::fromBlock(
			block: ['tiers' => ['public', 'confidential', 'secret'], 'tierProperty' => 'confidentialityTier', 'clearance' => ['confidential' => 'raadsleden']],
			properties: self::PROPERTIES
		);
		$this->assertContains(['group' => 'raadsleden', 'match' => ['confidentialityTier' => ['$in' => ['confidential', 'secret']]]], $rule->readRules());
		$this->assertCount(4, $rule->readRules(), 'no release rule without a releaseAtProperty');
	}

	public function testTheRenderMirrorDescribesTierGroundAndRelease(): void {
		$this->assertSame(
			['tier' => 'confidential', 'ground' => 'Gemeentewet art. 25', 'releaseAt' => null, 'released' => false],
			self::rule()->describe(['confidentialityTier' => 'confidential', 'confidentialityGround' => 'Gemeentewet art. 25'], self::now())
		);
		$this->assertSame(
			['tier' => 'confidential', 'ground' => null, 'releaseAt' => '2026-01-01T00:00:00+00:00', 'released' => true],
			self::rule()->describe(['confidentialityTier' => 'confidential', 'confidentialityReleaseUntil' => '2026-01-01T00:00:00+00:00'], self::now())
		);
		$this->assertSame('public', self::rule()->describe([], self::now())['tier']);
		$this->assertNull(self::rule(['clearance' => ['x' => 'y']])->describe(['confidentialityTier' => 'confidential'], self::now())['tier']);
	}
}
