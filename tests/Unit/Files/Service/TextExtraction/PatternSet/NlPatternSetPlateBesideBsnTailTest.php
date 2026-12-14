<?php

/**
 * Tail test for NlPatternSet: a plate beside a BSN, not overlapping it, is kept.
 *
 * A text naming both a BSN and, elsewhere, a licence plate yields both: the
 * plate is dropped only when a BSN already claims part of its span.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction\PatternSet;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlLicensePlates;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlPatternSet;
use OCA\OpenRegister\Formats\BsnFormat;
use OCA\OpenRegister\Formats\IdentifierFormats;
use OCA\OpenRegister\Formats\LicensePlateNlFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NlPatternSet::class)]
#[UsesClass(NlLicensePlates::class)]
#[UsesClass(LicensePlateNlFormat::class)]
#[UsesClass(BsnFormat::class)]
#[UsesClass(IdentifierFormats::class)]
final class NlPatternSetPlateBesideBsnTailTest extends TestCase {

	public function testAPlateBesideABsnIsKept(): void {
		$entities = (new NlPatternSet())->detect('BSN 111222333, voertuig met kenteken 12-GBK-3');

		$this->assertSame(
			[EntityRecognitionHandler::ENTITY_TYPE_SSN, EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE],
			array_column($entities, 'type')
		);
	}
}
