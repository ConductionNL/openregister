<?php

/**
 * ExpiredDraftLister failure paths: a search that answers no list, and a
 * count beyond the read cap that throws.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftExpiry;
use OCA\OpenRegister\Service\Object\DraftExpiryPair;
use OCA\OpenRegister\Service\Object\ExpiredDraftLister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Failure paths of the expired-draft listing.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ExpiredDraftLister::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftExpiryPair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExpiredDraftListRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExpiredDraftTally::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ExpiredDraftListerFailuresTest extends TestCase {

	/**
	 * A register and schema pair with ids 3 and 7.
	 *
	 * @return DraftExpiryPair The pair.
	 */
	private function pair(): DraftExpiryPair {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('woo');
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('besluit');

		return new DraftExpiryPair(register: $register, schema: $schema, cutoff: new DateTimeImmutable('2026-11-05T12:00:00+00:00'));
	}//end pair()

	/**
	 * A search that answers a count instead of a list stops the pair without a warning.
	 *
	 * @return void
	 */
	public function testANonListAnswerStopsThePair(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjects')->willReturn(0);
		$objects->expects($this->never())->method('countSearchObjects');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame([[], 0], (new ExpiredDraftLister(objects: $objects, logger: $logger))->expiredIn(pair: $this->pair()));
	}//end testANonListAnswerStopsThePair()

	/**
	 * A count that throws is logged and counts as zero; a full last page still counts at least one unread.
	 *
	 * @return void
	 */
	public function testAThrowingCountIsLoggedAndCountsZero(): void {
		$draft = new ObjectEntity();
		$draft->setUuid('old');
		$draft->setStatus('draft');
		$draft->setUpdated(new DateTime('2026-10-01'));

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->exactly(DraftExpiry::MAX_PAGES))->method('searchObjects')
			->willReturn(array_fill(0, DraftExpiry::PAGE_SIZE, $draft));
		$objects->expects($this->exactly(2))->method('countSearchObjects')->willThrowException(new RuntimeException('count gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with(
			'[DraftExpiry] The expired drafts beyond the read cap could not be counted',
			['register' => 'woo', 'schema' => 'besluit', 'exception' => 'count gone']
		);

		[$expired, $unread] = (new ExpiredDraftLister(objects: $objects, logger: $logger))->expiredIn(pair: $this->pair());

		$this->assertSame(['old'], $expired);
		$this->assertSame(1, $unread);
	}//end testAThrowingCountIsLoggedAndCountsZero()
}//end class
