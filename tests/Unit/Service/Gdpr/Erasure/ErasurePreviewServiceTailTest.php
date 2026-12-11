<?php

/**
 * Unit tests for previewing an erasure over hits already discovered.
 *
 * The runner discovers a subject's objects once and previews over those same hits,
 * so the preview must not discover again, must normalise the mode and trim the
 * subject exactly as a fresh preview does.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService;
use OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureCounters;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewRun;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewService;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureProtectionResolver;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter;
use OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ErasurePreviewService::previewFromHits().
 */
#[CoversClass(ErasurePreviewService::class)]
#[UsesClass(ErasureCounters::class)]
#[UsesClass(ErasurePreviewRun::class)]
#[UsesClass(ErasureBucket::class)]
#[UsesClass(SubjectQuery::class)]
class ErasurePreviewServiceTailTest extends TestCase {

	/**
	 * Previewing over given hits does not discover again, trims the subject and normalises the mode.
	 *
	 * @return void
	 */
	public function testPreviewFromHitsUsesTheGivenHitsAndNormalisesTheRequest(): void {
		$subjects = $this->createMock(DataSubjectRequestService::class);
		$subjects->expects($this->never())->method('findSubjectObjects');

		$service = new ErasurePreviewService(
			$subjects,
			$this->createMock(ErasureProtectionResolver::class),
			new ErasureCounters(
				$this->createMock(CoSubjectProbe::class),
				$this->createMock(ErasureScopeCounter::class),
				$this->createMock(SubjectPartyCounter::class)
			)
		);

		$preview = $service->previewFromHits(
			subject: new SubjectQuery(subjectId: '  999990019 ', type: 'bsn'),
			eraseMode: 'something-else',
			hits: []
		);

		self::assertSame('999990019', $preview['subject']);
		self::assertSame('bsn', $preview['type']);
		self::assertSame(DataSubjectRequestService::ERASE_MODE_PSEUDONYMISE, $preview['eraseMode']);
		self::assertSame(0, $preview['matchedCount']);
		self::assertSame([], $preview['items']);
		self::assertSame([], $preview['protected']);
		self::assertSame(ErasureBucket::emptyCounts(), $preview['counts']);
		self::assertSame(64, strlen($preview['digest']));
	}//end testPreviewFromHitsUsesTheGivenHitsAndNormalisesTheRequest()
}//end class
