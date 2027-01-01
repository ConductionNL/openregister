<?php

/**
 * BrpFamilySelection unit tests.
 *
 * Which relatives a family lookup asks, which answered relatives it keeps, and
 * the opaque reference that stands in for a relative's BSN.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpFamilySelection;
use OCA\OpenRegister\Service\Integration\Providers\BrpResidentScope;
use PHPUnit\Framework\TestCase;

/**
 * The pure selection and minimisation steps of a family lookup.
 *
 * @covers \OCA\OpenRegister\Service\Integration\Providers\BrpFamilySelection
 * @uses   \OCA\OpenRegister\Service\Integration\Providers\BrpPersonFacts
 * @uses   \OCA\OpenRegister\Service\Integration\Providers\BrpResidentScope
 */
final class BrpFamilySelectionTest extends TestCase {

	/**
	 * A resident with an ended and a current partnership and two children, one listed twice.
	 *
	 * @return array<string,mixed>
	 */
	private function resident(): array {
		return [
			'partners' => [
				['burgerservicenummer' => '100', 'ontbindingHuwelijkPartnerschap' => ['datum' => '2010-01-01']],
				['burgerservicenummer' => '200'],
			],
			'kinderen' => [
				['burgerservicenummer' => '300'],
				['burgerservicenummer' => ' 300 '],
				['burgerservicenummer' => '400'],
				'not a person',
			],
		];
	}//end resident()

	/**
	 * Only the asked relations are selected, an ended partnership is dropped and a BSN is asked once.
	 *
	 * @return void
	 */
	public function testSelectedKeepsAskedCurrentRelativesOnce(): void {
		$family = new BrpFamilySelection();

		$selected = $family->selected(resident: $this->resident(), relations: ['partner', 'child']);

		$this->assertSame(['200' => 'partner', '300' => 'child', '400' => 'child'], $selected);
		$this->assertSame(['300' => 'child', '400' => 'child'], $family->selected(resident: $this->resident(), relations: ['child']));
		$this->assertSame([200, 300, 400], $family->relativeBsns(resident: $this->resident()));
	}//end testSelectedKeepsAskedCurrentRelativesOnce()

	/**
	 * At most MAX_RELATIVES relatives are asked.
	 *
	 * @return void
	 */
	public function testSelectionIsCappedAtMaxRelatives(): void {
		$children = [];
		for ($i = 1; $i <= (BrpFamilySelection::MAX_RELATIVES + 5); $i++) {
			$children[] = ['burgerservicenummer' => 'c' . $i];
		}

		$selected = (new BrpFamilySelection())->selected(resident: ['kinderen' => $children], relations: ['child']);

		$this->assertCount(BrpFamilySelection::MAX_RELATIVES, $selected);
	}//end testSelectionIsCappedAtMaxRelatives()

	/**
	 * A reference is a truncated HMAC of resident and relative, keyed by the secret.
	 *
	 * @return void
	 */
	public function testReferenceIsATruncatedKeyedHash(): void {
		$family    = new BrpFamilySelection();
		$reference = $family->reference(residentBsn: '1', relativeBsn: '200', secret: 's');

		$this->assertSame(substr(hash_hmac('sha256', '1:200', 's'), 0, BrpFamilySelection::REFERENCE_LENGTH), $reference);
		$this->assertNotSame($reference, $family->reference(residentBsn: '1', relativeBsn: '200', secret: 't'));
		$this->assertNotSame($reference, $family->reference(residentBsn: '2', relativeBsn: '200', secret: 's'));
	}//end testReferenceIsATruncatedKeyedHash()

	/**
	 * A reference resolves only with a resident BSN, a secret and a well-formed reference.
	 *
	 * @return void
	 */
	public function testCanResolveNeedsBsnSecretAndAWellFormedReference(): void {
		$family = new BrpFamilySelection();
		$valid  = str_repeat('a', BrpFamilySelection::REFERENCE_LENGTH);

		$this->assertTrue($family->canResolve(residentBsn: '1', reference: $valid, secret: 's'));
		$this->assertFalse($family->canResolve(residentBsn: '', reference: $valid, secret: 's'));
		$this->assertFalse($family->canResolve(residentBsn: '1', reference: $valid, secret: ''));
		$this->assertFalse($family->canResolve(residentBsn: '1', reference: 'g' . substr($valid, 1), secret: 's'));
		$this->assertFalse($family->canResolve(residentBsn: '1', reference: substr($valid, 1), secret: 's'));
	}//end testCanResolveNeedsBsnSecretAndAWellFormedReference()

	/**
	 * A reference resolves to the current relative it was made for; an ended partner's or another resident's does not.
	 *
	 * @return void
	 */
	public function testRelativeWithReferenceFindsOnlyACurrentRelative(): void {
		$family = new BrpFamilySelection();
		$find   = fn (string $reference): ?string => $family->relativeWithReference(
			resident: $this->resident(),
			identity: ['residentBsn' => '1', 'reference' => $reference, 'secret' => 's']
		);

		$this->assertSame('400', $find($family->reference(residentBsn: '1', relativeBsn: '400', secret: 's')));
		$this->assertNull($find($family->reference(residentBsn: '1', relativeBsn: '100', secret: 's')));
		$this->assertNull($find($family->reference(residentBsn: '9', relativeBsn: '400', secret: 's')));
	}//end testRelativeWithReferenceFindsOnlyACurrentRelative()

	/**
	 * The answer rows hold a reference, never a BSN; dead and unasked relatives are dropped, and so are
	 * relatives elsewhere when only the same address counts.
	 *
	 * @return void
	 */
	public function testResultsAreMinimisedAndFiltered(): void {
		$family = new BrpFamilySelection();
		$calls  = [
			'relationOf' => ['200' => 'partner', '300' => 'child', '400' => 'child'],
			'relatives' => [
				['burgerservicenummer' => '200', 'naam' => ['volledigeNaam' => 'P'], 'verblijfplaats' => ['adresseerbaarObjectIdentificatie' => 'A1']],
				['burgerservicenummer' => '300', 'overlijden' => ['datum' => '2020-01-01']],
				['burgerservicenummer' => '400', 'naam' => ['volledigeNaam' => 'K'], 'verblijfplaats' => ['adresseerbaarObjectIdentificatie' => 'A2']],
				['burgerservicenummer' => '500'],
			],
		];

		$all  = $family->results(resident: new BrpResidentScope(bsn: '1', address: 'A1', sameAddressOnly: false), calls: $calls, secret: 's');
		$here = $family->results(resident: new BrpResidentScope(bsn: '1', address: 'A1', sameAddressOnly: true), calls: $calls, secret: 's');

		$this->assertSame(['partner', 'child'], array_column($all, 'relation'));
		$this->assertSame([true, false], array_column($all, 'sameAddress'));
		$this->assertSame($family->reference(residentBsn: '1', relativeBsn: '200', secret: 's'), $all[0]['reference']);
		$this->assertStringNotContainsString('200', json_encode($all[0]));
		$this->assertSame(['P'], array_column($here, 'name'));
	}//end testResultsAreMinimisedAndFiltered()
}//end class
