<?php

/**
 * ImageDetection::checkedClasses(): the classes the detectors that ran checked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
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

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Service\File\ImageDetection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\ImageDetection::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ImageDetectionTailW12Test extends TestCase {

	public function testCheckedClassesMergesDedupesAndSortsOnlyDetectorsThatRan(): void {
		$detection = new ImageDetection(
			detected: true,
			detectors: [
				'anonymiq' => ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'classes' => ['plate', 'face']],
				'broken' => ['status' => ImageDetection::DETECTOR_FAILED, 'reason' => 'timeout'],
				'second' => ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'classes' => ['signature', 'face']],
			]
		);

		$this->assertSame(['face', 'plate', 'signature'], $detection->checkedClasses());
	}//end testCheckedClassesMergesDedupesAndSortsOnlyDetectorsThatRan()

	public function testCheckedClassesIsUnknownWhenARunningDetectorDidNotSay(): void {
		$detection = new ImageDetection(
			detected: true,
			detectors: [
				'anonymiq' => ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'classes' => ['face']],
				'silent' => ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null],
			]
		);

		$this->assertNull($detection->checkedClasses());
	}//end testCheckedClassesIsUnknownWhenARunningDetectorDidNotSay()

	public function testCheckedClassesIsUnknownWhenNothingRan(): void {
		$detection = new ImageDetection(
			detected: true,
			detectors: [
				'anonymiq' => ['status' => ImageDetection::DETECTOR_NOT_INSTALLED, 'reason' => 'absent', 'classes' => ['face']],
			]
		);

		$this->assertNull($detection->checkedClasses());
		$this->assertNull((new ImageDetection(detected: true))->checkedClasses());
	}//end testCheckedClassesIsUnknownWhenNothingRan()

	public function testCheckedClassesIsEmptyWhenTheRunningDetectorCheckedNothing(): void {
		$detection = new ImageDetection(
			detected: true,
			detectors: ['anonymiq' => ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'classes' => []]]
		);

		$this->assertSame([], $detection->checkedClasses());
	}//end testCheckedClassesIsEmptyWhenTheRunningDetectorCheckedNothing()
}//end class
