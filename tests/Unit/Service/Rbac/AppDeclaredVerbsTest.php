<?php

/**
 * The app-declared verb list tolerates a missing or failing source and keeps only real names.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\AppDeclaredVerbs;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AppDeclaredVerbsTest extends TestCase {

	protected function setUp(): void {
		(new AppDeclaredVerbs())->useSource(null);
	}

	protected function tearDown(): void {
		(new AppDeclaredVerbs())->useSource(null);
	}

	public function testWithoutASourceNoVerbIsDeclared(): void {
		$this->assertSame([], (new AppDeclaredVerbs())->names());
	}

	public function testTheSourceNamesAreReturned(): void {
		$verbs = new AppDeclaredVerbs();
		$verbs->useSource(static fn (): array => ['approve', 'publish']);

		$this->assertSame(['approve', 'publish'], $verbs->names());
	}

	public function testEmptyAndNonStringNamesAreDropped(): void {
		$verbs = new AppDeclaredVerbs();
		$verbs->useSource(static fn (): array => ['approve', '', 7, null, ['x'], 'publish']);

		$this->assertSame(['approve', 'publish'], $verbs->names());
	}

	public function testAFailingSourceDeclaresNoVerb(): void {
		$verbs = new AppDeclaredVerbs();
		$verbs->useSource(static function (): array {
			throw new RuntimeException('the app is not installed');
		});

		$this->assertSame([], $verbs->names());
	}

	public function testTheSourceIsSharedAcrossInstancesUntilItIsCleared(): void {
		(new AppDeclaredVerbs())->useSource(static fn (): array => ['approve']);

		$this->assertSame(['approve'], (new AppDeclaredVerbs())->names());

		(new AppDeclaredVerbs())->useSource(null);

		$this->assertSame([], (new AppDeclaredVerbs())->names());
	}
}
