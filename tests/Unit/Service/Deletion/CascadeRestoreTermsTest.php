<?php

/**
 * CascadeRestoreTermsTest: the words a cascade restore speaks keep their values, and the service still answers to them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stored audit actions and the response classes are contract; the service keeps them as aliases.
 */
#[CoversClass(CascadeRestoreTerms::class)]
final class CascadeRestoreTermsTest extends TestCase {

	/**
	 * The audit actions are the strings a delete wrote, so a restore finds them.
	 *
	 * @return void
	 */
	public function testTheAuditActionsAreTheStoredStrings(): void {
		$this->assertSame(expected: 'referential_integrity.cascade_delete', actual: CascadeRestoreTerms::ACTION_CASCADE_DELETE);
		$this->assertSame(expected: 'referential_integrity.set_null', actual: CascadeRestoreTerms::ACTION_SET_NULL);
		$this->assertSame(expected: 'referential_integrity.set_default', actual: CascadeRestoreTerms::ACTION_SET_DEFAULT);
	}//end testTheAuditActionsAreTheStoredStrings()

	/**
	 * Every class is listed once, and the skipped ones are the three a restore leaves alone.
	 *
	 * @return void
	 */
	public function testTheClassesAreListedAndTheSkippedOnesAreThreeOfThem(): void {
		$this->assertSame(
			expected: ['restore', 'relink', 'changed', 'gone', 'already', 'forbidden'],
			actual: CascadeRestoreTerms::CLASSES
		);
		$this->assertSame(expected: ['changed', 'gone', 'already'], actual: CascadeRestoreTerms::SKIPPED_CLASSES);
		$this->assertSame(expected: [], actual: array_diff(CascadeRestoreTerms::SKIPPED_CLASSES, CascadeRestoreTerms::CLASSES));
	}//end testTheClassesAreListedAndTheSkippedOnesAreThreeOfThem()

	/**
	 * The limits a restore works to.
	 *
	 * @return void
	 */
	public function testTheLimitsAreTheDocumentedOnes(): void {
		$this->assertSame(expected: 5000, actual: CascadeRestoreTerms::MAX_ROWS);
		$this->assertSame(expected: 300, actual: CascadeRestoreTerms::CASCADE_SPAN_SECONDS);
	}//end testTheLimitsAreTheDocumentedOnes()

	/**
	 * The service still answers to every constant callers outside the folder use.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsEveryConstantAsAnAlias(): void {
		$service = new \ReflectionClass(CascadeRestoreService::class);
		$terms   = new \ReflectionClass(CascadeRestoreTerms::class);
		$this->assertSame(expected: $terms->getConstants(), actual: $service->getConstants());
	}//end testTheServiceKeepsEveryConstantAsAnAlias()
}//end class
