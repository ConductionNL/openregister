<?php

/**
 * The redaction profile is chosen by name, document type, organisation default, then the shipped Woo profile.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use InvalidArgumentException;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver::class)]
class ProfileResolverTest extends TestCase {

	private function profile(string $slug, array $fields = []): array {
		return array_merge(['@self' => ['slug' => $slug, 'uuid' => 'uuid-'.$slug], 'name' => ucfirst($slug), 'layer' => 'local', 'active' => true], $fields);
	}

	private function shipped(): array {
		return $this->profile('woo', ['name' => 'Woo', 'layer' => 'base', 'redact' => ['PERSON']]);
	}

	private function chosen(array $profiles, array $context, ?string $fileType = null): array {
		$result = (new ProfileResolver())->resolve($profiles, $context, $fileType);

		return [$result['chosenBy'], ((array) ($result['profile']['@self'] ?? []))['slug'] ?? $result['profile']['slug']];
	}

	public function testANamedProfileWins(): void {
		$profiles = [
			$this->shipped(),
			$this->profile('besluiten-openbaar', ['documentTypes' => ['besluit']]),
			$this->profile('intern', ['isDefault' => true]),
			$this->profile('zwaar', ['name' => 'Zwaar anonimiseren']),
		];

		$this->assertSame(['named', 'zwaar'], $this->chosen($profiles, ['profile' => 'zwaar', 'documentType' => 'besluit']));
		$this->assertSame(['named', 'zwaar'], $this->chosen($profiles, ['profile' => 'Zwaar anonimiseren']));
	}

	public function testADocumentTypeBindingIsUsed(): void {
		$profiles = [$this->shipped(), $this->profile('besluiten-openbaar', ['documentTypes' => ['besluit']]), $this->profile('intern', ['isDefault' => true])];

		$this->assertSame(['documentType', 'besluiten-openbaar'], $this->chosen($profiles, ['documentType' => 'besluit']));
		$this->assertSame(['documentType', 'besluiten-openbaar'], $this->chosen($profiles, [], 'besluit'), 'the file metadata type counts too');
		$this->assertSame(['documentType', 'besluiten-openbaar'], $this->chosen($profiles, ['documentType' => 'besluit'], 'brief'), 'the call wins over the file');
	}

	public function testTheOrganisationDefaultIsUsedWhenNothingIsNamed(): void {
		$profiles = [
			$this->shipped(),
			$this->profile('besluiten-openbaar', ['documentTypes' => ['besluit']]),
			$this->profile('tweede', ['isDefault' => true, '@self' => ['slug' => 'tweede', 'uuid' => 'uuid-b']]),
			$this->profile('eerste', ['isDefault' => true, '@self' => ['slug' => 'eerste', 'uuid' => 'uuid-a']]),
			$this->profile('base-default', ['isDefault' => true, 'layer' => 'base', '@self' => ['slug' => 'base-default', 'uuid' => 'uuid-0']]),
		];

		$this->assertSame(['organisationDefault', 'eerste'], $this->chosen($profiles, ['documentType' => 'brief']));
	}

	public function testTheWooProfileIsTheFallback(): void {
		$this->assertSame(['woo', 'woo'], $this->chosen([$this->shipped(), $this->profile('ander')], []));

		$lost = (new ProfileResolver())->resolve([], []);
		$this->assertSame('woo', $lost['chosenBy']);
		$this->assertSame(ProfileResolver::WOO_PROFILE, $lost['profile'], 'a register without the Woo profile still gets it as shipped');
	}

	public function testTwoBindingsForOneTypeAreRefused(): void {
		$profiles = [$this->profile('een', ['documentTypes' => ['besluit']]), $this->profile('twee', ['documentTypes' => ['besluit', 'brief']])];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('2 redaction profiles are bound to document type "besluit"; one may be.');
		(new ProfileResolver())->resolve($profiles, ['documentType' => 'besluit']);
	}

	public function testAnUnknownNamedProfileIsRefusedNotReplaced(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('There is no redaction profile "geheim".');
		(new ProfileResolver())->resolve([$this->shipped(), $this->profile('intern', ['isDefault' => true])], ['profile' => 'geheim']);
	}

	public function testInactiveAndOverriddenProfilesNeverApply(): void {
		$profiles = [
			$this->shipped(),
			$this->profile('woo-lokaal', ['overrides' => 'woo', 'redact' => ['PERSON', 'IBAN']]),
			$this->profile('uit', ['active' => false, 'documentTypes' => ['besluit'], 'isDefault' => true]),
		];

		$this->assertSame(['woo', 'woo'], $this->chosen([$this->shipped(), $profiles[2]], ['documentType' => 'besluit']), 'an inactive binding and default are skipped');

		$this->expectException(InvalidArgumentException::class);
		(new ProfileResolver())->resolve($profiles, ['profile' => 'uit']);
	}

	public function testALocalOverrideReplacesTheShippedWooProfile(): void {
		$override = $this->profile('woo-lokaal', ['overrides' => 'woo', 'isDefault' => true]);

		$this->assertSame(['organisationDefault', 'woo-lokaal'], $this->chosen([$this->shipped(), $override], []));
		$this->assertSame(ProfileResolver::WOO_PROFILE, (new ProfileResolver())->resolve([$this->shipped(), $this->profile('woo-uit', ['overrides' => 'woo', 'active' => false])], [])['profile']);
	}

	public function testASecondBindingOfADocumentTypeIsAConflictAtSave(): void {
		$resolver = new ProfileResolver();
		$others   = [
			$this->profile('besluiten-openbaar', ['documentTypes' => ['besluit', 'beschikking']]),
			$this->profile('oud', ['documentTypes' => ['brief'], 'active' => false]),
		];

		$this->assertSame(
			['besluit' => 'uuid-besluiten-openbaar'],
			$resolver->bindingConflicts($this->profile('nieuw', ['documentTypes' => ['besluit', 'brief', ' ']]), $others)
		);
		$this->assertSame([], $resolver->bindingConflicts($this->profile('besluiten-openbaar', ['documentTypes' => ['besluit']]), $others), 'an update of the same profile is no conflict');
		$this->assertSame([], $resolver->bindingConflicts($this->profile('nieuw', ['documentTypes' => ['besluit'], 'active' => false]), $others), 'an inactive profile binds nothing');
	}

	public function testASlugMatchWinsOverANameMatchOnAnotherProfile(): void {
		$profiles = [
			$this->profile('eerste', ['name' => 'tweede']),
			$this->profile('tweede', ['name' => 'Iets anders']),
		];

		$this->assertSame(['named', 'tweede'], $this->chosen($profiles, ['profile' => 'tweede']));
	}

	public function testABaseProfileCannotOverrideAnother(): void {
		$profiles = [
			$this->shipped(),
			$this->profile('ander', ['layer' => 'base', 'overrides' => 'woo']),
		];

		$this->assertSame(['named', 'woo'], $this->chosen($profiles, ['profile' => 'woo']));
	}

	public function testConflictsNameTheLastProfileBindingEachType(): void {
		$others = [
			$this->profile('een', ['documentTypes' => ['besluit', '7']]),
			$this->profile('twee', ['documentTypes' => ['besluit']]),
		];

		$this->assertSame(
			[7 => 'uuid-een', 'besluit' => 'uuid-twee'],
			(new ProfileResolver())->bindingConflicts($this->profile('nieuw', ['documentTypes' => ['7', 'besluit']]), $others)
		);
	}
}
