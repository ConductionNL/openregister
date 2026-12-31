<?php

/**
 * MasterDataAnnotationValidators hands out each annotation validator behind its interface.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\Merge\MergeAnnotationValidator;
use OCA\OpenRegister\Service\Quality\DedupAnnotationValidator;
use OCA\OpenRegister\Service\Quality\MasterDataAnnotationValidators;
use OCA\OpenRegister\Service\Quality\QualityAnnotationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\MasterDataAnnotationValidators::class)]
final class MasterDataAnnotationValidatorsTest extends TestCase {

	/**
	 * Each factory answers a fresh validator of its kind.
	 *
	 * @return void
	 */
	public function testEachFactoryAnswersItsValidator(): void {
		$this->assertInstanceOf(QualityAnnotationValidator::class, MasterDataAnnotationValidators::quality());
		$this->assertInstanceOf(DedupAnnotationValidator::class, MasterDataAnnotationValidators::dedup());
		$this->assertInstanceOf(MergeAnnotationValidator::class, MasterDataAnnotationValidators::merge());
		$this->assertNotSame(MasterDataAnnotationValidators::merge(), MasterDataAnnotationValidators::merge());
	}//end testEachFactoryAnswersItsValidator()
}//end class
