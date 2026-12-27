<?php

/**
 * ExampleSetLinkMint: mints an example set's access link once the guard admits the object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the example-set link mint step (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkMint;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkMint
 * @uses   \OCA\OpenRegister\Service\Sharing\LinkMintRequest
 * @uses   \OCA\OpenRegister\Service\Sharing\AccessLinkTerms
 */
class ExampleSetLinkMintTest extends TestCase {

	/**
	 * A mint step over the given guard answer and link service.
	 *
	 * @param bool              $admits Whether the guard admits the object.
	 * @param AccessLinkService $links  The link service.
	 *
	 * @return ExampleSetLinkMint The mint step.
	 */
	private function mintStep(bool $admits, AccessLinkService $links): ExampleSetLinkMint {
		$guard = $this->createMock(AccessLinkMintGuard::class);
		$guard->method('mayMint')->willReturnCallback(
			function (string $subjectType, string $subjectId) use ($admits): bool {
				$this->assertSame([AccessLink::SUBJECT_OBJECT, 'o-1'], [$subjectType, $subjectId]);
				return $admits;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([[AccessLinkMintGuard::class, $guard], [AccessLinkService::class, $links]]);

		return new ExampleSetLinkMint(container: $container);
	}//end mintStep()

	/**
	 * An admitted link is minted by its declared account over the object, with the row's terms.
	 *
	 * @return void
	 */
	public function testAnAdmittedLinkIsMintedWithTheRowsTerms(): void {
		$links = $this->createMock(AccessLinkService::class);
		$links->expects($this->once())->method('mint')->willReturnCallback(
			function (LinkMintRequest $request): array {
				$this->assertSame(['anna', AccessLink::SUBJECT_OBJECT, 'o-1'], [$request->minter, $request->subjectType, $request->subjectId]);
				$this->assertSame(['read'], $request->terms->capabilities);
				$this->assertSame('2027-01-01T00:00:00+00:00', $request->terms->expiresAt);
				$this->assertSame('Voor de buren', $request->terms->label);
				return ['id' => 7];
			}
		);

		$data = ['object' => 'o-1', 'createdBy' => 'anna', 'capabilities' => ['x' => 'read'], 'expiresAt' => '2027-01-01T00:00:00+00:00'];

		$this->assertSame(['id' => 7], $this->mintStep(admits: true, links: $links)->mint(data: $data, label: 'Voor de buren'));
	}//end testAnAdmittedLinkIsMintedWithTheRowsTerms()

	/**
	 * A link the guard refuses is never minted, and the refusal names the account and the object.
	 *
	 * @return void
	 */
	public function testARefusedLinkIsNotMinted(): void {
		$links = $this->createMock(AccessLinkService::class);
		$links->expects($this->never())->method('mint');

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('"anna" may not read object "o-1", so may not publish it at a link');

		$this->mintStep(admits: false, links: $links)->mint(data: ['object' => 'o-1', 'createdBy' => 'anna', 'expiresAt' => ''], label: null);
	}//end testARefusedLinkIsNotMinted()

	/**
	 * A link's address comes from the link service, by its anchor.
	 *
	 * @return void
	 */
	public function testTheLinkUrlComesFromTheLinkService(): void {
		$links = $this->createMock(AccessLinkService::class);
		$links->method('linkUrl')->with('abc')->willReturn('https://cloud.example/l/abc');

		$this->assertSame('https://cloud.example/l/abc', $this->mintStep(admits: true, links: $links)->linkUrl(anchor: 'abc'));
	}//end testTheLinkUrlComesFromTheLinkService()
}//end class
