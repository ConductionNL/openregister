<?php

/**
 * Direct test of when a processing purpose is bound and usable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ProcessingPurpose;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ProcessingPurpose::isBound(), isUsable() and the serialised `bound` flag.
 */
class ProcessingPurposeStateTest extends TestCase {

	/**
	 * Status, activity uuid, and whether the purpose is bound and usable.
	 *
	 * @return array<string, array{string, string|null, bool, bool}>
	 */
	public static function purposes(): array {
		return [
			'active and bound' => [ProcessingPurpose::STATUS_ACTIVE, 'act-1', true, true],
			'active, no activity' => [ProcessingPurpose::STATUS_ACTIVE, null, false, false],
			'active, empty activity' => [ProcessingPurpose::STATUS_ACTIVE, '', false, false],
			'retired and bound' => [ProcessingPurpose::STATUS_RETIRED, 'act-1', true, false],
			'retired, no activity' => [ProcessingPurpose::STATUS_RETIRED, null, false, false],
		];
	}//end purposes()

	/**
	 * A purpose is bound when it names an activity, and usable only when it is also active.
	 *
	 * @param string      $status       The purpose status.
	 * @param string|null $activityUuid The bound activity.
	 * @param bool        $bound        Whether it is bound.
	 * @param bool        $usable       Whether it is usable.
	 *
	 * @return void
	 */
	#[DataProvider('purposes')]
	public function testBoundAndUsable(string $status, ?string $activityUuid, bool $bound, bool $usable): void {
		$purpose = new ProcessingPurpose();
		$purpose->setStatus($status);
		$purpose->setActivityUuid($activityUuid);

		$this->assertSame($bound, $purpose->isBound());
		$this->assertSame($usable, $purpose->isUsable());
		$this->assertSame($bound, $purpose->jsonSerialize()['bound']);
	}//end testBoundAndUsable()

	/**
	 * A new purpose is active and unbound; `bound` follows `activityUuid`.
	 *
	 * @return void
	 */
	public function testDefaultsAndKeyOrder(): void {
		$purpose = new ProcessingPurpose();
		$this->assertSame(ProcessingPurpose::STATUS_ACTIVE, $purpose->getStatus());
		$this->assertFalse($purpose->isUsable());

		$this->assertSame(
			['id', 'uuid', 'code', 'name', 'description', 'activity', 'activityUuid', 'bound', 'organisationId', 'status', 'created', 'updated'],
			array_keys($purpose->jsonSerialize())
		);
	}//end testDefaultsAndKeyOrder()
}//end class
