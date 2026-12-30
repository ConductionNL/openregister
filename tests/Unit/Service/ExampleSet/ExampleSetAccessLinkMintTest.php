<?php

/**
 * Unit test for ExampleSetAccessLinkMint: an example set mints an access link as the declared
 * account only when the guard lets that account publish the object, and carries the declared terms.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Unit test for ExampleSetAccessLinkMint.
 */
#[CoversClass(ExampleSetAccessLinkMint::class)]
class ExampleSetAccessLinkMintTest extends TestCase {

	/**
	 * Core's mint port.
	 *
	 * @var DeclaredObjectLinkMintInterface&MockObject
	 */
	private DeclaredObjectLinkMintInterface $port;

	/**
	 * The unit under test.
	 *
	 * @var ExampleSetAccessLinkMint
	 */
	private ExampleSetAccessLinkMint $mint;

	/**
	 * Build the mint over a container that hands out the port mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->port = $this->createMock(DeclaredObjectLinkMintInterface::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(DeclaredObjectLinkMintInterface::class)->willReturn($this->port);

		$this->mint = new ExampleSetAccessLinkMint(container: $container);
	}//end setUp()

	/**
	 * A permitted link is minted as the declared account with the declared capabilities, expiry and label.
	 *
	 * @return void
	 */
	public function testMintsTheLinkAsTheDeclaredAccountWithTheDeclaredTerms(): void {
		$this->port->method('mayPublishObject')->with('obj-1')->willReturn(true);

		$seen = null;
		$this->port->expects($this->once())->method('mintObjectLink')->willReturnCallback(
			function (string $minter, string $objectUuid, AccessLinkTerms $terms) use (&$seen): array {
				$seen = [$minter, $objectUuid, $terms];
				return ['token' => 'abc'];
			}
		);

		$link = $this->mint->mint(
			data: [
				'object'       => 'obj-1',
				'createdBy'    => 'alice',
				'capabilities' => ['read', 'comment'],
				'expiresAt'    => '2027-01-31',
				'label'        => 'Inspection copy',
			]
		);

		$this->assertSame(['token' => 'abc'], $link);
		$this->assertSame('alice', $seen[0]);
		$this->assertSame('obj-1', $seen[1]);
		$this->assertSame(['read', 'comment'], $seen[2]->capabilities);
		$this->assertSame('2027-01-31', $seen[2]->expiresAt);
		$this->assertSame('Inspection copy', $seen[2]->label);
	}//end testMintsTheLinkAsTheDeclaredAccountWithTheDeclaredTerms()

	/**
	 * A row without a label mints with no label, and one without capabilities mints read only.
	 *
	 * @return void
	 */
	public function testARowWithoutLabelOrCapabilitiesMintsWithNeither(): void {
		$this->port->method('mayPublishObject')->willReturn(true);

		$seen = null;
		$this->port->method('mintObjectLink')->willReturnCallback(
			function (string $minter, string $objectUuid, AccessLinkTerms $terms) use (&$seen): array {
				$seen = $terms;
				return [];
			}
		);

		$this->mint->mint(data: ['object' => 'obj-2', 'createdBy' => 'bob', 'expiresAt' => '2027-02-01']);

		$this->assertNull($seen->label);
		$this->assertSame([], $seen->capabilities);
	}//end testARowWithoutLabelOrCapabilitiesMintsWithNeither()

	/**
	 * When the guard refuses, the exception names the account and the object and nothing is minted.
	 *
	 * @return void
	 */
	public function testRefusesWhenTheAccountMayNotPublishTheObject(): void {
		$this->port->method('mayPublishObject')->with('obj-3')->willReturn(false);
		$this->port->expects($this->never())->method('mintObjectLink');

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('"carol" may not read object "obj-3", so may not publish it at a link');

		$this->mint->mint(data: ['object' => 'obj-3', 'createdBy' => 'carol', 'expiresAt' => '2027-03-01']);
	}//end testRefusesWhenTheAccountMayNotPublishTheObject()
}//end class
