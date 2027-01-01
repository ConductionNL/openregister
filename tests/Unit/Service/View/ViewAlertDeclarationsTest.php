<?php

/**
 * ViewAlertDeclarations answers as ViewAlert's own static readers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\View
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\View;

use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCA\OpenRegister\Service\View\ViewAlert;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The port gives what the statics give, and refuses what they refuse, naming the same field.
 */
final class ViewAlertDeclarationsTest extends TestCase {

	/**
	 * Request bodies and what declaredIn makes of them.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bodies(): array {
		return [
			'not mentioned' => [['name' => 'x']],
			'cleared'       => [['alert' => null]],
			'declared'      => [['alert' => ['operator' => 'gte', 'threshold' => 5]]],
		];
	}

	#[DataProvider('bodies')]
	public function testDeclaredInAnswersAsTheStatic(array $body): void {
		$this->assertSame(ViewAlert::declaredIn(body: $body), (new ViewAlertDeclarations())->declaredIn(body: $body));
	}

	public function testParseReadsTheSameAlert(): void {
		$raw = ['operator' => 'lte', 'threshold' => 3, 'recipients' => ['teamlead'], 'channels' => ['mail'], 'every' => 3600];

		$alert = (new ViewAlertDeclarations())->parse(raw: $raw);

		$this->assertInstanceOf(ViewAlert::class, $alert);
		$this->assertSame(ViewAlert::parse(raw: $raw)?->jsonSerialize(), $alert->jsonSerialize());
		$this->assertNull((new ViewAlertDeclarations())->parse(raw: null));
	}

	public function testCanonicalIsTheStoredFormOfTheParsedAlert(): void {
		$raw = ['operator' => 'gte', 'threshold' => 5, 'recipients' => ['user:alice'], 'every' => 600];

		$this->assertSame(ViewAlert::parse(raw: $raw)?->jsonSerialize(), (new ViewAlertDeclarations())->canonical(raw: $raw));
		$this->assertNull((new ViewAlertDeclarations())->canonical(raw: null));
	}

	public function testCanonicalRefusesAMalformedAlertNamingTheSameField(): void {
		try {
			(new ViewAlertDeclarations())->canonical(raw: ['operator' => 'gte', 'threshold' => 'many']);
			$this->fail('a malformed alert was read');
		} catch (InvalidViewAlertException $refusal) {
			$this->assertSame('alert.threshold', $refusal->getField());
		}
	}

	public function testAMalformedAlertIsRefusedNamingTheSameField(): void {
		try {
			(new ViewAlertDeclarations())->parse(raw: ['operator' => 'sideways', 'threshold' => 3]);
			$this->fail('a malformed alert was read');
		} catch (InvalidViewAlertException $refusal) {
			$this->assertSame('alert.operator', $refusal->getField());
		}
	}
}
