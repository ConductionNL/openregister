<?php

/**
 * Unit tests for the appraisal spellings.
 *
 * Pins that the alias lists, the accepted-spelling list and the canonical map
 * of `Appraisal` agree with each other, so a sweep and a reader never disagree
 * about what a stored value means.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\Appraisal;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Appraisal constants.
 */
class AppraisalTest extends TestCase {

	/**
	 * Every accepted spelling resolves to a canonical appraisal.
	 *
	 * @return void
	 */
	public function testEveryAcceptedSpellingHasACanonicalAppraisal(): void {
		foreach (Appraisal::ALL_ALIASES as $alias) {
			$this->assertArrayHasKey($alias, Appraisal::CANONICAL);
			$this->assertContains(Appraisal::CANONICAL[$alias], Appraisal::ALL);
		}

		$this->assertEqualsCanonicalizing(Appraisal::ALL_ALIASES, array_keys(Appraisal::CANONICAL));
	}//end testEveryAcceptedSpellingHasACanonicalAppraisal()

	/**
	 * Each alias list holds exactly the spellings the canonical map sends to that appraisal.
	 *
	 * @return void
	 */
	public function testAliasListsMatchTheCanonicalMap(): void {
		$lists = [
			Appraisal::DESTROY => Appraisal::DESTROY_ALIASES,
			Appraisal::ANONYMISE => Appraisal::ANONYMISE_ALIASES,
			Appraisal::NOT_YET_DETERMINED => Appraisal::NOT_YET_DETERMINED_ALIASES,
		];

		foreach ($lists as $canonical => $aliases) {
			$mapped = array_keys(array_filter(Appraisal::CANONICAL, static fn (string $to): bool => $to === $canonical));
			$this->assertEqualsCanonicalizing($mapped, $aliases);
		}
	}//end testAliasListsMatchTheCanonicalMap()

	/**
	 * Canonical spellings resolve to themselves and are all listed.
	 *
	 * @return void
	 */
	public function testCanonicalSpellingsMapToThemselves(): void {
		foreach (Appraisal::ALL as $appraisal) {
			$this->assertSame($appraisal, Appraisal::CANONICAL[$appraisal]);
		}

		$this->assertSame(Appraisal::ALL, array_values(array_unique(Appraisal::ALL)));
	}//end testCanonicalSpellingsMapToThemselves()

	/**
	 * The Dutch spellings resolve to the matching appraisal.
	 *
	 * @return void
	 */
	public function testDutchSpellingsResolve(): void {
		$this->assertSame(Appraisal::RETAIN_PERMANENTLY, Appraisal::CANONICAL['bewaren']);
		$this->assertSame(Appraisal::RETAIN_PERMANENTLY, Appraisal::CANONICAL['blijvend_bewaren']);
		$this->assertSame(Appraisal::DESTROY, Appraisal::CANONICAL['vernietigen']);
		$this->assertSame(Appraisal::ANONYMISE, Appraisal::CANONICAL['anonymiseren']);
		$this->assertSame(Appraisal::ANONYMISE, Appraisal::CANONICAL['anonymize']);
		$this->assertSame(Appraisal::NOT_YET_DETERMINED, Appraisal::CANONICAL['nog_niet_bepaald']);
	}//end testDutchSpellingsResolve()
}//end class
