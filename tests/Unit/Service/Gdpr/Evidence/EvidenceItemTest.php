<?php

/**
 * Unit tests for EvidenceItem
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence;

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins a harvested evidence item: what it keeps, its default status and
 * payload, and the record shape it writes into a case's `evidence` list.
 */
#[CoversClass(EvidenceItem::class)]
final class EvidenceItemTest extends TestCase {

	/**
	 * The three statuses are the strings the case's evidence records carry.
	 *
	 * @return void
	 */
	public function testStatusConstantsAreTheRecordedStrings(): void {
		$this->assertSame('collected', EvidenceItem::STATUS_COLLECTED);
		$this->assertSame('pending', EvidenceItem::STATUS_PENDING);
		$this->assertSame('failed', EvidenceItem::STATUS_FAILED);
	}//end testStatusConstantsAreTheRecordedStrings()

	/**
	 * An item built with only a source and a hash is collected and has no payload.
	 *
	 * @return void
	 */
	public function testDefaultsAreCollectedWithoutPayload(): void {
		$item = new EvidenceItem(sourceId: 'files', contentHash: 'sha256:abc');

		$this->assertSame('files', $item->getSourceId());
		$this->assertSame('sha256:abc', $item->getContentHash());
		$this->assertSame(EvidenceItem::STATUS_COLLECTED, $item->getStatus());
		$this->assertSame([], $item->getPayload());
	}//end testDefaultsAreCollectedWithoutPayload()

	/**
	 * The getters return the status and payload the item was given.
	 *
	 * @return void
	 */
	public function testGettersReturnWhatWasGiven(): void {
		$payload = ['subject' => 'p-1', 'pages' => 3];
		$item    = new EvidenceItem(
			sourceId: 'crm',
			contentHash: 'sha256:def',
			status: EvidenceItem::STATUS_FAILED,
			payload: $payload
		);

		$this->assertSame('crm', $item->getSourceId());
		$this->assertSame('sha256:def', $item->getContentHash());
		$this->assertSame(EvidenceItem::STATUS_FAILED, $item->getStatus());
		$this->assertSame($payload, $item->getPayload());
	}//end testGettersReturnWhatWasGiven()

	/**
	 * The evidence record holds the source, hash and status, in that order, and never the payload.
	 *
	 * @return void
	 */
	public function testEvidenceRecordLeavesThePayloadOut(): void {
		$item = new EvidenceItem(
			sourceId: 'mail',
			contentHash: 'sha256:123',
			status: EvidenceItem::STATUS_PENDING,
			payload: ['body' => 'personal data']
		);

		$this->assertSame(
			['sourceId' => 'mail', 'contentHash' => 'sha256:123', 'status' => 'pending'],
			$item->toEvidenceRecord()
		);
	}//end testEvidenceRecordLeavesThePayloadOut()
}//end class
