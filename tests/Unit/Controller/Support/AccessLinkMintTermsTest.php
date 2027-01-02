<?php

/**
 * Unit tests for the terms of a mint request and its journey check.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AccessLinkHolderRequest;
use OCA\OpenRegister\Controller\Support\AccessLinkMintTerms;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The terms come from the request; only an `edit` object link with a journey is asked about its journey.
 */
#[CoversClass(AccessLinkMintTerms::class)]
class AccessLinkMintTermsTest extends TestCase {

	/**
	 * Build the terms reader over a request without parameters.
	 *
	 * @param LinkJourneyGuard|null $journeys The journey guard.
	 *
	 * @return AccessLinkMintTerms The reader.
	 */
	private function terms(?LinkJourneyGuard $journeys): AccessLinkMintTerms {
		return new AccessLinkMintTerms(holderRequest: new AccessLinkHolderRequest(request: $this->createMock(IRequest::class)), journeys: $journeys);
	}//end terms()

	/**
	 * A mint request over the given subject with the given capabilities and journey.
	 *
	 * @param string      $subjectType  The subject type.
	 * @param array       $capabilities The capabilities.
	 * @param string|null $journey      The journey.
	 *
	 * @return LinkMintRequest The request.
	 */
	private function mintRequest(string $subjectType, array $capabilities, ?string $journey): LinkMintRequest {
		return new LinkMintRequest(
			minter: 'alice',
			subjectType: $subjectType,
			subjectId: ' uuid-1 ',
			terms: new AccessLinkTerms(capabilities: $capabilities, journey: $journey)
		);
	}//end mintRequest()

	/**
	 * The requested terms read the capabilities and the trimmed parameters.
	 *
	 * @return void
	 */
	public function testTheTermsComeFromTheRequest(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['capabilities', [], 'read,edit'],
				['expiresAt', null, ' 2027-02-01 '],
				['password', null, null],
				['label', null, 'Buurman'],
				['journey', null, 'j-1'],
			]
		);

		$terms = (new AccessLinkMintTerms(holderRequest: new AccessLinkHolderRequest(request: $request), journeys: null))->requested();

		$this->assertSame(['read', 'edit'], $terms->capabilities);
		$this->assertSame('2027-02-01', $terms->expiresAt);
		$this->assertNull($terms->password);
		$this->assertSame('Buurman', $terms->label);
		$this->assertSame('j-1', $terms->journey);
	}//end testTheTermsComeFromTheRequest()

	/**
	 * Without a journey, without `edit` or on another subject there is nothing to refuse.
	 *
	 * @return void
	 */
	public function testOnlyAnEditObjectLinkWithAJourneyIsAsked(): void {
		$guard = $this->createMock(LinkJourneyGuard::class);
		$guard->expects($this->never())->method('mintRefusal');
		$terms = $this->terms(journeys: $guard);

		$this->assertNull($terms->journeyRefusal(mintRequest: $this->mintRequest(AccessLink::SUBJECT_OBJECT, [AccessLink::CAP_EDIT], ' ')));
		$this->assertNull($terms->journeyRefusal(mintRequest: $this->mintRequest(AccessLink::SUBJECT_OBJECT, [AccessLink::CAP_READ], 'j-1')));
		$this->assertNull($terms->journeyRefusal(mintRequest: $this->mintRequest('register', [AccessLink::CAP_EDIT], 'j-1')));
	}//end testOnlyAnEditObjectLinkWithAJourneyIsAsked()

	/**
	 * An `edit` object link with a journey asks the guard, or is refused without one.
	 *
	 * @return void
	 */
	public function testAnEditJourneyAsksTheGuard(): void {
		$guard = $this->createMock(LinkJourneyGuard::class);
		$guard->expects($this->once())->method('mintRefusal')->with('uuid-1', 'j-1')->willReturn('No.');

		$request = $this->mintRequest(AccessLink::SUBJECT_OBJECT, [' EDIT '], 'j-1');
		$this->assertSame('No.', $this->terms(journeys: $guard)->journeyRefusal(mintRequest: $request));
		$this->assertSame('Links that change a record are not available.', $this->terms(journeys: null)->journeyRefusal(mintRequest: $request));
	}//end testAnEditJourneyAsksTheGuard()
}//end class
