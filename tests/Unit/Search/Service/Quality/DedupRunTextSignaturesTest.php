<?php

/**
 * Tests for the file signatures a DedupRun carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use PHPUnit\Framework\TestCase;

/**
 * A run scores no text rule until it is given the objects' file signatures, and giving them leaves the run itself unchanged.
 */
final class DedupRunTextSignaturesTest extends TestCase {
	private const SIGNATURES = ['u-1' => [[1, 2, 3]], 'u-2' => []];

	public function testARunCarriesNoSignaturesByDefault(): void {
		self::assertNull((new DedupRun(register: 'r', schema: 's'))->getTextSignatures());
	}

	public function testWithTextSignaturesGivesACopyCarryingThem(): void {
		$run    = new DedupRun(register: 'r', schema: 's');
		$scored = $run->withTextSignatures(signatures: self::SIGNATURES);

		self::assertNotSame($run, $scored);
		self::assertSame(self::SIGNATURES, $scored->getTextSignatures());
		self::assertNull($run->getTextSignatures());
		self::assertNull($scored->withTextSignatures(signatures: null)->getTextSignatures());
	}

	public function testTheSignaturesSurviveSettingTheObjects(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$run = (new DedupRun(register: 'r', schema: 's'))->withTextSignatures(signatures: self::SIGNATURES)->withObjects(objects: [$object]);

		self::assertSame(self::SIGNATURES, $run->getTextSignatures());
		self::assertSame([$object], $run->getObjects());
	}
}
