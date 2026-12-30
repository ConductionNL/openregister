<?php

/**
 * What stays of a far record's `@self` beside a link's projection.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-relations-that-travel-and-what-they-expose/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\LinkExposure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * `LinkExposure::envelope()` called directly: only `RenderObject` reached it before.
 */
#[CoversClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
class LinkExposureEnvelopeTest extends TestCase {

	/**
	 * A far record's `@self` with identity, display and other metadata.
	 *
	 * @return array<string, mixed> The `@self`.
	 */
	private function self(): array {
		return [
			'id' => 'b1c2',
			'register' => 7,
			'schema' => 12,
			'name' => 'Z-2026-001',
			'description' => 'Bezwaar tegen de aanslag',
			'summary' => 'Bezwaar',
			'image' => null,
			'slug' => 'z-2026-001',
			'owner' => 'jan',
			'organisation' => 'org-1',
			'created' => '2026-12-01T10:00:00+00:00',
			'uri' => 'https://example.test/objects/b1c2',
		];
	}//end self()

	/**
	 * Identity always stays; metadata that is neither identity nor display goes.
	 *
	 * @return void
	 */
	public function testIdentityStaysAndOtherMetadataGoes(): void {
		$envelope = (new LinkExposure())->envelope(self: $this->self(), shown: []);

		$this->assertSame(['id' => 'b1c2', 'register' => 7, 'schema' => 12], $envelope);
	}//end testIdentityStaysAndOtherMetadataGoes()

	/**
	 * A display field stays only when its value is shown by the projection.
	 *
	 * @return void
	 */
	public function testADisplayFieldStaysOnlyWhenItsValueIsShown(): void {
		$shown = [
			'zaaknummer' => 'Z-2026-001',
			'omschrijving' => LinkExposure::WITHHELD,
			'kort' => 'Bezwaar',
		];

		$envelope = (new LinkExposure())->envelope(self: $this->self(), shown: $shown);

		$this->assertSame(
			['id' => 'b1c2', 'register' => 7, 'schema' => 12, 'name' => 'Z-2026-001', 'summary' => 'Bezwaar'],
			$envelope
		);
		$this->assertArrayNotHasKey('description', $envelope);
		$this->assertArrayNotHasKey('slug', $envelope);
	}//end testADisplayFieldStaysOnlyWhenItsValueIsShown()

	/**
	 * A display field holding the withheld marker never stays, although the
	 * projection holds that marker for every withheld property.
	 *
	 * @return void
	 */
	public function testTheWithheldMarkerIsNeverADisplayValue(): void {
		$self = array_replace($this->self(), ['name' => LinkExposure::WITHHELD]);

		$envelope = (new LinkExposure())->envelope(self: $self, shown: ['bsn' => LinkExposure::WITHHELD]);

		$this->assertArrayNotHasKey('name', $envelope);
	}//end testTheWithheldMarkerIsNeverADisplayValue()

	/**
	 * The value comparison is strict: a number shown is not the same text.
	 *
	 * @return void
	 */
	public function testTheComparisonIsStrict(): void {
		$self = array_replace($this->self(), ['name' => '42']);

		$envelope = (new LinkExposure())->envelope(self: $self, shown: ['nummer' => 42]);

		$this->assertArrayNotHasKey('name', $envelope);
	}//end testTheComparisonIsStrict()

	/**
	 * A display value equal to an identity value is shown anyway, so it stays.
	 *
	 * @return void
	 */
	public function testADisplayValueThatIsTheIdentityStays(): void {
		$self = array_replace($this->self(), ['slug' => 'b1c2']);

		$envelope = (new LinkExposure())->envelope(self: $self, shown: []);

		$this->assertSame('b1c2', $envelope['slug']);
		$this->assertArrayNotHasKey('name', $envelope);
	}//end testADisplayValueThatIsTheIdentityStays()
}//end class
