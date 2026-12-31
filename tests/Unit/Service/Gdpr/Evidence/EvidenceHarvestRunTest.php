<?php

/**
 * Unit tests for EvidenceHarvestRun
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

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestRun;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceItem;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceMerge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the harvest run: it carries the case uuid, the loaded payload and the
 * one merge every provider adds to, unchanged.
 */
#[CoversClass(EvidenceHarvestRun::class)]
#[UsesClass(EvidenceMerge::class)]
#[UsesClass(EvidenceItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\Case\CasePayload::class)]
final class EvidenceHarvestRunTest extends TestCase {

	/**
	 * The run hands back the case uuid and payload it was opened with.
	 *
	 * @return void
	 */
	public function testRunKeepsTheCaseAndItsPayload(): void {
		$data = ['subject' => 'p-1', 'evidence' => [['contentHash' => 'h1']]];
		$run  = new EvidenceHarvestRun(caseUuid: 'case-1', data: $data, merge: new EvidenceMerge(data: $data));

		$this->assertSame('case-1', $run->caseUuid);
		$this->assertSame($data, $run->data);
	}//end testRunKeepsTheCaseAndItsPayload()

	/**
	 * What a provider merges through the run lands in the very merge the run was opened with.
	 *
	 * @return void
	 */
	public function testProvidersShareTheRunsMerge(): void {
		$merge = new EvidenceMerge(data: []);
		$run   = new EvidenceHarvestRun(caseUuid: 'case-2', data: [], merge: $merge);

		$run->merge->merge(items: [new EvidenceItem(sourceId: 'files', contentHash: 'h2')]);

		$this->assertSame($merge, $run->merge);
		$this->assertTrue($merge->changed());
		$this->assertSame(
			[['sourceId' => 'files', 'contentHash' => 'h2', 'status' => 'collected']],
			$merge->evidence()
		);
	}//end testProvidersShareTheRunsMerge()
}//end class
