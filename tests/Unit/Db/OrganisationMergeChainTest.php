<?php

/**
 * OrganisationMergeChain: a merged organisation resolves to the end of its merge chain.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMergeChain;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationMergeChain::class)]
final class OrganisationMergeChainTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * A fresh logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A chain over the given merged-into links; an unknown uuid does not exist, "dup" is ambiguous.
	 *
	 * @param array<string, string|null> $mergedInto Uuid to the uuid it was merged into.
	 *
	 * @return OrganisationMergeChain
	 */
	private function chain(array $mergedInto): OrganisationMergeChain {
		return new OrganisationMergeChain(
			$this->logger,
			static function (string $uuid) use ($mergedInto): Organisation {
				if ($uuid === 'dup') {
					throw new MultipleObjectsReturnedException('two');
				}

				if (array_key_exists($uuid, $mergedInto) === false) {
					throw new DoesNotExistException('none');
				}

				$organisation = new Organisation();
				$organisation->setUuid($uuid);
				$organisation->setMergedInto($mergedInto[$uuid]);

				return $organisation;
			}
		);
	}//end chain()

	/**
	 * An organisation that was never merged is itself.
	 *
	 * @return void
	 */
	public function testAnUnmergedOrganisationIsItself(): void {
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame('a', $this->chain(['a' => null])->resolve('a'));
		$this->assertSame('a', $this->chain(['a' => ''])->resolve('a'));
		$this->assertSame('a', $this->chain(['a' => 'a'])->resolve('a'));
	}//end testAnUnmergedOrganisationIsItself()

	/**
	 * A chain is followed to its end.
	 *
	 * @return void
	 */
	public function testAChainIsFollowedToItsEnd(): void {
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame('c', $this->chain(['a' => 'b', 'b' => 'c', 'c' => null])->resolve('a'));
	}//end testAChainIsFollowedToItsEnd()

	/**
	 * A link to an organisation that cannot be loaded stops on the last one that could.
	 *
	 * @return void
	 */
	public function testAnUnloadableLinkStopsOnTheLastVerifiedUuid(): void {
		$this->assertSame('a', $this->chain(['a' => 'gone'])->resolve('a'));
		$this->assertSame('a', $this->chain(['a' => 'dup'])->resolve('a'));
		$this->assertSame('x', $this->chain([])->resolve('x'));
	}//end testAnUnloadableLinkStopsOnTheLastVerifiedUuid()

	/**
	 * A cycle stops on the node before it closes and is logged.
	 *
	 * @return void
	 */
	public function testACycleStopsAndIsLogged(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'Organisation merge chain contains a cycle; stopping resolution',
			['organisation' => 'a', 'at' => 'c']
		);

		$this->assertSame('c', $this->chain(['a' => 'b', 'b' => 'c', 'c' => 'a'])->resolve('a'));
	}//end testACycleStopsAndIsLogged()

	/**
	 * A cycle further down the chain, not back to the start, is caught as a cycle too.
	 *
	 * @return void
	 */
	public function testACycleDownTheChainIsCaught(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'Organisation merge chain contains a cycle; stopping resolution',
			['organisation' => 'a', 'at' => 'c']
		);

		$this->assertSame('c', $this->chain(['a' => 'b', 'b' => 'c', 'c' => 'b'])->resolve('a'));
	}//end testACycleDownTheChainIsCaught()

	/**
	 * A chain longer than sixteen hops stops on the last uuid it loaded and is logged; fifteen hops still reach the end.
	 *
	 * @return void
	 */
	public function testAChainBeyondTheHopLimitStops(): void {
		$links = [];
		for ($i = 0; $i < 20; $i++) {
			$links['o' . $i] = 'o' . ($i + 1);
		}

		$links['o20'] = null;
		$this->logger->expects($this->once())->method('warning')->with(
			'Organisation merge chain exceeded the hop limit; stopping resolution',
			['organisation' => 'o0', 'at' => 'o15']
		);

		$this->assertSame('o15', $this->chain($links)->resolve('o0'));
		$this->assertSame('o20', $this->chain($links)->resolve('o5'));
	}//end testAChainBeyondTheHopLimitStops()
}//end class
