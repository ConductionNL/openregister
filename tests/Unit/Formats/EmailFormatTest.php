<?php

/**
 * Unit tests for EmailFormat (or-form-and-journey-registry task 4.2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\EmailFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An address passes only when PHP's filter and the form clients' pattern
 * (`fixtures/form-validations.js`, `validateEmail`) both accept it.
 *
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-named-formats-must-replace-the-app-local-validator-forks
 */
#[CoversClass(\OCA\OpenRegister\Formats\EmailFormat::class)]
class EmailFormatTest extends TestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function accepted(): array {
		return [
			'plain' => ['jan@voorbeeld.nl'],
			'dots, plus and hyphen' => ['jan.de-vries+post@sub.voorbeeld.co.uk'],
			'percent and underscore' => ['j_an%x@voorbeeld.nl'],
			'capitals' => ['Jan@Voorbeeld.NL'],
		];
	}//end accepted()

	#[DataProvider('accepted')]
	public function testAnAddressIsAccepted(string $value): void {
		$this->assertTrue((new EmailFormat())->validate($value), $value);
	}//end testAnAddressIsAccepted()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function refused(): array {
		return [
			// Refused by the client pattern, accepted by PHP's filter alone.
			'a one-letter top-level domain' => ['jan@voorbeeld.n'],
			'an address literal' => ['jan@[127.0.0.1]'],
			// Accepted by the client pattern, refused by PHP's filter.
			'two dots in a row' => ['jan..vries@voorbeeld.nl'],
			'a dot before the at sign' => ['jan.@voorbeeld.nl'],
			'a domain label starting with a hyphen' => ['jan@-voorbeeld.nl'],
			// Refused by both.
			'no domain' => ['jan@'],
			'no top-level domain' => ['jan@localhost'],
			'a numeric top-level domain' => ['jan@voorbeeld.123'],
			'a non-ascii local part' => ['jän@voorbeeld.nl'],
			'a leading space' => [' jan@voorbeeld.nl'],
			'no at sign' => ['jan-at-voorbeeld.nl'],
			'empty' => [''],
			'not a string' => [42],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testANonAddressIsRefused(mixed $value): void {
		$this->assertFalse((new EmailFormat())->validate($value), var_export($value, true));
	}//end testANonAddressIsRefused()
}//end class
