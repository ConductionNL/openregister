<?php

/**
 * TranslationStatus: the stored workflow values of a translation row, named outside Core.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Kernel\Contracts\Value\TranslationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranslationStatus.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
#[CoversClass(TranslationStatus::class)]
class TranslationStatusTest extends TestCase {

	/**
	 * The values are the ones stored in rows already written, so they never change.
	 *
	 * @return void
	 */
	public function testTheValuesAreTheStoredOnes(): void {
		$this->assertSame('draft', TranslationStatus::DRAFT);
		$this->assertSame('machine_translated', TranslationStatus::MACHINE_TRANSLATED);
		$this->assertSame('human_reviewed', TranslationStatus::HUMAN_REVIEWED);
		$this->assertSame('approved', TranslationStatus::APPROVED);
	}

	/**
	 * The entity's status constants are these values, and every one is an accepted status.
	 *
	 * @return void
	 */
	public function testTheEntityNamesTheSameValues(): void {
		$this->assertSame(TranslationStatus::DRAFT, Translation::STATUS_DRAFT);
		$this->assertSame(TranslationStatus::MACHINE_TRANSLATED, Translation::STATUS_MACHINE_TRANSLATED);
		$this->assertSame(TranslationStatus::HUMAN_REVIEWED, Translation::STATUS_HUMAN_REVIEWED);
		$this->assertSame(TranslationStatus::APPROVED, Translation::STATUS_APPROVED);
		$statuses = [
			TranslationStatus::DRAFT,
			TranslationStatus::MACHINE_TRANSLATED,
			TranslationStatus::HUMAN_REVIEWED,
			TranslationStatus::APPROVED,
		];
		foreach ($statuses as $status) {
			$this->assertContains($status, Translation::ALL_STATUSES);
		}
	}
}
