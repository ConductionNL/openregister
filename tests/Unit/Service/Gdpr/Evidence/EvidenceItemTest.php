<?php

/**
 * An evidence item exposes what it holds and leaves its payload out of the evidence record.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceItem;
use PHPUnit\Framework\TestCase;

class EvidenceItemTest extends TestCase {

	public function testAnItemIsCollectedWithoutPayloadByDefault(): void {
		$item = new EvidenceItem('mail-1', 'abc123');

		$this->assertSame('mail-1', $item->getSourceId());
		$this->assertSame('abc123', $item->getContentHash());
		$this->assertSame(EvidenceItem::STATUS_COLLECTED, $item->getStatus());
		$this->assertSame([], $item->getPayload());
	}

	public function testTheEvidenceRecordCarriesTheSourceHashAndStatusButNotThePayload(): void {
		$item = new EvidenceItem('file-9', 'def456', EvidenceItem::STATUS_FAILED, ['body' => 'personal data']);

		$this->assertSame(['body' => 'personal data'], $item->getPayload());
		$this->assertSame(
			['sourceId' => 'file-9', 'contentHash' => 'def456', 'status' => 'failed'],
			$item->toEvidenceRecord()
		);
	}

	public function testThePendingStatusIsKept(): void {
		$item = new EvidenceItem('note-3', '0', EvidenceItem::STATUS_PENDING);

		$this->assertSame('pending', $item->getStatus());
		$this->assertSame('pending', $item->toEvidenceRecord()['status']);
	}
}
