<?php

/**
 * PinnedStepOutput: the pinned records a dry run uses for a step (#2070).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\PinnedStepOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Covers absent, valid and malformed pins.
 */
class PinnedStepOutputTest extends TestCase {
	public function testAStepWithoutAPinHasNone(): void {
		self::assertNull((new PinnedStepOutput())->itemsOf(['id' => 'a', 'type' => 'http']));
		self::assertNull((new PinnedStepOutput())->itemsOf(['id' => 'a', 'pinnedOutput' => null]));
	}

	public function testEachRecordBecomesAnItemShapedAsTheEngineShapesThem(): void {
		$items = (new PinnedStepOutput())->itemsOf(['pinnedOutput' => [['status' => 'open'], []]]);

		self::assertSame([FlowItems::item(json: ['status' => 'open']), FlowItems::item(json: [])], $items);
	}

	/**
	 * @param mixed $pin A malformed pin.
	 */
	#[DataProvider('malformedPins')]
	public function testAMalformedPinIsRefused(mixed $pin): void {
		$this->expectException(UnexpectedValueException::class);
		(new PinnedStepOutput())->itemsOf(['pinnedOutput' => $pin]);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformedPins(): array {
		return [
			'a string'             => ['open'],
			'a single record'      => [['status' => 'open']],
			'a list of scalars'    => [[1, 2]],
			'a list of lists'      => [[['open', 'closed']]],
		];
	}
}
