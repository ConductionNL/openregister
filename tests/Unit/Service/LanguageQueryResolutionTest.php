<?php

/**
 * LanguageQueryResolutionTest
 *
 * `?_lang=` / `?language=` choose the language a register's translatable
 * values are read in. Resolving against a register used to look at
 * Accept-Language only, so every query language fell back to the
 * register's first language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\LanguageService;
use PHPUnit\Framework\TestCase;

final class LanguageQueryResolutionTest extends TestCase {

	private const REGISTER = ['nl', 'en', 'de', 'fr'];

	private function service(string $preferred, string $source, array $accepted = []): LanguageService {
		$service = new LanguageService();
		$service->setPreferredLanguage($preferred);
		$service->setRequestedLanguageSource($source);
		$service->setAcceptedLanguages($accepted);
		return $service;
	}//end service()

	public function testAQueryLanguageTheRegisterOffersIsUsed(): void {
		$service = $this->service(preferred: 'de', source: 'query');

		self::assertSame('de', $service->resolveLanguageForRegister(self::REGISTER));
		self::assertFalse($service->isFallbackUsed());
	}//end testAQueryLanguageTheRegisterOffersIsUsed()

	public function testAQueryLanguageWinsOverAcceptLanguage(): void {
		self::assertSame('en', $this->service(preferred: 'en', source: 'query', accepted: ['nl'])->resolveLanguageForRegister(self::REGISTER));
	}//end testAQueryLanguageWinsOverAcceptLanguage()

	public function testAQueryRegionFallsBackToItsBaseLanguage(): void {
		self::assertSame('en', $this->service(preferred: 'en-GB', source: 'query')->resolveLanguageForRegister(self::REGISTER));
	}//end testAQueryRegionFallsBackToItsBaseLanguage()

	public function testAQueryLanguageTheRegisterLacksFallsBackToAcceptLanguageThenTheDefault(): void {
		self::assertSame('en', $this->service(preferred: 'es', source: 'query', accepted: ['en'])->resolveLanguageForRegister(self::REGISTER));

		$service = $this->service(preferred: 'es', source: 'query');
		self::assertSame('nl', $service->resolveLanguageForRegister(self::REGISTER));
		self::assertTrue($service->isFallbackUsed());
	}//end testAQueryLanguageTheRegisterLacksFallsBackToAcceptLanguageThenTheDefault()

	public function testAHeaderLanguageIsNotTreatedAsAQuery(): void {
		self::assertSame('nl', $this->service(preferred: 'de', source: 'header', accepted: ['nl'])->resolveLanguageForRegister(self::REGISTER));
	}//end testAHeaderLanguageIsNotTreatedAsAQuery()
}//end class
