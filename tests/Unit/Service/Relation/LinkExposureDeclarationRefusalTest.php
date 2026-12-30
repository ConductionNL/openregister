<?php

/**
 * Direct tests for LinkExposure::declarationRefusal() and declaresExposure().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Relation\ExposureDeclaration;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ExposureDeclaration::class)]
final class LinkExposureDeclarationRefusalTest extends TestCase {

	private const FAR = ['naam', 'kvkNummer', 'plaats', '10'];

	/**
	 * A relation type declares exposure only with an `exposes` list.
	 *
	 * @return void
	 */
	public function testDeclaresExposure(): void {
		$exposure = new LinkExposure();

		$this->assertTrue($exposure->declaresExposure(['exposes' => []]));
		$this->assertTrue($exposure->declaresExposure(['exposes' => ['naam']]));
		$this->assertFalse($exposure->declaresExposure(['exposes' => 'naam']));
		$this->assertFalse($exposure->declaresExposure(['exposes' => null]));
		$this->assertFalse($exposure->declaresExposure([]));
	}

	/**
	 * Without an exposes list, or when every exposed name is a far property, nothing is refused.
	 *
	 * @return void
	 */
	public function testAcceptedDeclarations(): void {
		$this->assertNull($this->refusal([]));
		$this->assertNull($this->refusal(['exposes' => 'naam']));
		$this->assertNull($this->refusal(['exposes' => []]));
		$this->assertNull($this->refusal(['exposes' => ['naam', 'plaats']]));
	}

	/**
	 * The first unnamed or undeclared exposed property is refused, naming the relation type; names compare exactly.
	 *
	 * @return void
	 */
	public function testFirstBadPropertyIsRefused(): void {
		$this->assertSame(
			'relation type "werkgever" exposes "telefoon", which the linked schema does not declare',
			$this->refusal(['exposes' => ['naam', 'telefoon', '']])
		);
		$this->assertSame('relation type "werkgever" exposes an unnamed property', $this->refusal(['exposes' => ['', 'telefoon']]));
		$this->assertSame(
			'relation type "werkgever" exposes "Naam", which the linked schema does not declare',
			$this->refusal(['exposes' => ['Naam']])
		);
		$this->assertSame(
			'relation type "werkgever" exposes "1e1", which the linked schema does not declare',
			$this->refusal(['exposes' => ['1e1']]),
			'names compare strictly, never as numbers'
		);
	}

	/**
	 * The refusal for one relation type over the far schema's properties.
	 *
	 * @param array<string, mixed> $relationType The relation type.
	 *
	 * @return string|null
	 */
	private function refusal(array $relationType): ?string {
		return (new LinkExposure())->declarationRefusal(new ExposureDeclaration($relationType, self::FAR, 'werkgever'));
	}
}
