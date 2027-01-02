<?php

/**
 * Unit tests for DeclaredObjectLinkMint: the guard decides for an object, and the mint names the object and the terms.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\DeclaredObjectLinkMint;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use PHPUnit\Framework\TestCase;

/**
 * The port asks the guard about an object subject and mints an object link with the declared terms.
 */
class DeclaredObjectLinkMintTest extends TestCase {

	/**
	 * The guard is asked about the object as an `object` subject, and its answer is returned as it is.
	 *
	 * @return void
	 */
	public function testTheGuardDecidesForTheObjectSubject(): void {
		$asked = [];
		$guard = $this->createMock(AccessLinkMintGuardInterface::class);
		$guard->method('mayMint')->willReturnCallback(function (string $subjectType, string $subjectId) use (&$asked): bool {
			$asked[] = [$subjectType, $subjectId];
			return $subjectId === 'readable';
		});
		$mint = new DeclaredObjectLinkMint(guard: $guard, links: $this->createMock(AccessLinkServiceInterface::class));

		$this->assertTrue($mint->mayPublishObject(objectUuid: 'readable'));
		$this->assertFalse($mint->mayPublishObject(objectUuid: 'hidden'));
		$this->assertSame([[AccessLink::SUBJECT_OBJECT, 'readable'], [AccessLink::SUBJECT_OBJECT, 'hidden']], $asked);
	}//end testTheGuardDecidesForTheObjectSubject()

	/**
	 * The minted request names the minter, the object and the declared terms; the service's answer comes back.
	 *
	 * @return void
	 */
	public function testTheMintCarriesTheMinterTheObjectAndTheTerms(): void {
		$seen  = null;
		$links = $this->createMock(AccessLinkServiceInterface::class);
		$links->expects($this->once())->method('mint')->willReturnCallback(function (LinkMintRequest $request) use (&$seen): array {
			$seen = $request;
			return ['uuid' => 'link-1'];
		});
		$mint = new DeclaredObjectLinkMint(guard: $this->createMock(AccessLinkMintGuardInterface::class), links: $links);

		$result = $mint->mintObjectLink(
			minter: 'esra.demir',
			objectUuid: 'obj-1',
			terms: new AccessLinkTerms(capabilities: ['read'], expiresAt: '2027-01-31T00:00:00+00:00', label: 'Voor Sanne')
		);

		$this->assertSame(['uuid' => 'link-1'], $result);
		$this->assertSame('esra.demir', $seen->minter);
		$this->assertSame(AccessLink::SUBJECT_OBJECT, $seen->subjectType);
		$this->assertSame('obj-1', $seen->subjectId);
		$this->assertSame(['read'], $seen->terms->capabilities);
		$this->assertSame('2027-01-31T00:00:00+00:00', $seen->terms->expiresAt);
		$this->assertSame('Voor Sanne', $seen->terms->label);
	}//end testTheMintCarriesTheMinterTheObjectAndTheTerms()
}//end class
