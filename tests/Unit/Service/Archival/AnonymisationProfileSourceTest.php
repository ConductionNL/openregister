<?php

/**
 * Tests for AnonymisationProfileSource: the schema's archival annotation and the profile's name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Archival\AnonymisationProfileSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AnonymisationProfileSource::class)]
final class AnonymisationProfileSourceTest extends TestCase {

	/**
	 * The source keeps the annotation and the profile name it was given.
	 *
	 * @return void
	 */
	public function testItHoldsTheAnnotationAndTheName(): void {
		$annotation = ['anonymisation' => ['naam' => 'remove']];

		$source = new AnonymisationProfileSource(annotation: $annotation, profileName: 'zaak-statistiek');

		$this->assertSame($annotation, $source->annotation);
		$this->assertSame('zaak-statistiek', $source->profileName);
	}//end testItHoldsTheAnnotationAndTheName()

	/**
	 * Without a name the profile goes by the empty string, as before the split.
	 *
	 * @return void
	 */
	public function testTheNameDefaultsToEmpty(): void {
		$this->assertSame('', (new AnonymisationProfileSource(annotation: []))->profileName);
	}//end testTheNameDefaultsToEmpty()
}//end class
