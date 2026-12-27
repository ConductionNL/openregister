<?php

/**
 * Tests for ExampleSetLinkMint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMinterInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkMint;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The link minting split from ExampleSetAccessLinks: the guard decides, the link service mints.
 */
final class ExampleSetLinkMintTest extends TestCase {

	private AccessLinkMintGuard $guard;

	private AccessLinkService $links;

	protected function setUp(): void {
		$this->guard = $this->createMock(AccessLinkMintGuard::class);
		$this->links = $this->createMock(AccessLinkService::class);
	}//end setUp()

	private function minter(): ExampleSetLinkMint {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			[AccessLinkMintGuard::class, $this->guard],
			[AccessLinkMinterInterface::class, $this->links],
		]);

		return new ExampleSetLinkMint(container: $container);
	}//end minter()

	public function testAnAdmittedAccountMintsWithTheDeclaredTerms(): void {
		$this->guard->expects($this->once())->method('mayMint')->with(AccessLink::SUBJECT_OBJECT, 'obj-1')->willReturn(true);
		$this->links->expects($this->once())->method('mint')->willReturnCallback(
			function (LinkMintRequest $request): array {
				$this->assertSame('alice', $request->minter);
				$this->assertSame(AccessLink::SUBJECT_OBJECT, $request->subjectType);
				$this->assertSame('obj-1', $request->subjectId);
				$this->assertSame(['read'], $request->terms->capabilities);
				$this->assertSame('2027-01-01T00:00:00+00:00', $request->terms->expiresAt);
				$this->assertSame('Inspection', $request->terms->label);
				return ['id' => 7, 'uuid' => 'link-7'];
			}
		);

		$link = $this->minter()->mint(
			data: ['object' => 'obj-1', 'createdBy' => 'alice', 'capabilities' => ['read'], 'expiresAt' => '2027-01-01T00:00:00+00:00', 'label' => 'Inspection']
		);

		$this->assertSame(['id' => 7, 'uuid' => 'link-7'], $link);
	}//end testAnAdmittedAccountMintsWithTheDeclaredTerms()

	public function testARowWithoutALabelMintsWithoutOne(): void {
		$this->guard->method('mayMint')->willReturn(true);
		$this->links->expects($this->once())->method('mint')->willReturnCallback(
			function (LinkMintRequest $request): array {
				$this->assertNull($request->terms->label);
				$this->assertSame([], $request->terms->capabilities);
				return ['id' => 1, 'uuid' => 'link-1'];
			}
		);

		$this->minter()->mint(data: ['object' => 'obj-1', 'createdBy' => 'alice', 'expiresAt' => '2027-01-01T00:00:00+00:00']);
	}//end testARowWithoutALabelMintsWithoutOne()

	public function testARefusedAccountMintsNothing(): void {
		$this->guard->method('mayMint')->willReturn(false);
		$this->links->expects($this->never())->method('mint');

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('"bob" may not read object "obj-1", so may not publish it at a link');

		$this->minter()->mint(data: ['object' => 'obj-1', 'createdBy' => 'bob', 'expiresAt' => '2027-01-01T00:00:00+00:00']);
	}//end testARefusedAccountMintsNothing()

	public function testTheUrlComesFromTheLinkService(): void {
		$this->links->expects($this->once())->method('linkUrl')->with('anchor-1')->willReturn('https://cloud.example/s/anchor-1');

		$this->assertSame('https://cloud.example/s/anchor-1', $this->minter()->url(anchor: 'anchor-1'));
	}//end testTheUrlComesFromTheLinkService()
}//end class
