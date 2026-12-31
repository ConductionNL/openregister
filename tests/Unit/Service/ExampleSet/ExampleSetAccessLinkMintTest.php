<?php

/**
 * The mint step of an example set's access link: the guard is asked first,
 * and the link is minted as the declared account with the row's terms.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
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

use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(ExampleSetAccessLinkMint::class)]
#[UsesClass(AccessLinkTerms::class)]
#[UsesClass(ExampleSetException::class)]
final class ExampleSetAccessLinkMintTest extends TestCase {

	/**
	 * A mint over a port the test controls.
	 *
	 * @param DeclaredObjectLinkMintInterface $port The mint port.
	 *
	 * @return ExampleSetAccessLinkMint
	 */
	private function mintOver(DeclaredObjectLinkMintInterface $port): ExampleSetAccessLinkMint {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(DeclaredObjectLinkMintInterface::class)->willReturn($port);

		return new ExampleSetAccessLinkMint($container);
	}//end mintOver()

	/**
	 * A link the guard allows is minted as the declared account, with the row's capabilities, expiry and label.
	 *
	 * @return void
	 */
	public function testAnAllowedLinkIsMintedWithTheRowsTerms(): void {
		$port = $this->createMock(DeclaredObjectLinkMintInterface::class);
		$port->method('mayPublishObject')->with('obj-1')->willReturn(true);
		$port->expects(self::once())->method('mintObjectLink')->with(
			'alice',
			'obj-1',
			self::callback(
				static fn (AccessLinkTerms $terms): bool => $terms->capabilities === ['read', 'comment']
					&& $terms->expiresAt === '2027-01-31'
					&& $terms->label === 'For the client'
			)
		)->willReturn(['token' => 't-1']);

		$link = $this->mintOver(port: $port)->mint(
			data: [
				'object'       => 'obj-1',
				'createdBy'    => 'alice',
				'capabilities' => ['first' => 'read', 'second' => 'comment'],
				'expiresAt'    => '2027-01-31',
				'label'        => 'For the client',
			]
		);

		self::assertSame(['token' => 't-1'], $link);
	}//end testAnAllowedLinkIsMintedWithTheRowsTerms()

	/**
	 * A row without capabilities or a label mints a link with none and no label.
	 *
	 * @return void
	 */
	public function testARowWithoutCapabilitiesOrLabelMintsWithNone(): void {
		$port = $this->createMock(DeclaredObjectLinkMintInterface::class);
		$port->method('mayPublishObject')->willReturn(true);
		$port->expects(self::once())->method('mintObjectLink')->with(
			'bob',
			'obj-2',
			self::callback(static fn (AccessLinkTerms $terms): bool => $terms->capabilities === [] && $terms->label === null)
		)->willReturn([]);

		$this->mintOver(port: $port)->mint(data: ['object' => 'obj-2', 'createdBy' => 'bob', 'expiresAt' => '2027-02-01']);
	}//end testARowWithoutCapabilitiesOrLabelMintsWithNone()

	/**
	 * When the guard refuses, nothing is minted and the refusal names the account and the object.
	 *
	 * @return void
	 */
	public function testARefusedLinkIsNotMinted(): void {
		$port = $this->createMock(DeclaredObjectLinkMintInterface::class);
		$port->method('mayPublishObject')->willReturn(false);
		$port->expects(self::never())->method('mintObjectLink');

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('"carol" may not read object "obj-3", so may not publish it at a link');

		$this->mintOver(port: $port)->mint(data: ['object' => 'obj-3', 'createdBy' => 'carol', 'expiresAt' => '2027-03-01']);
	}//end testARefusedLinkIsNotMinted()
}//end class
