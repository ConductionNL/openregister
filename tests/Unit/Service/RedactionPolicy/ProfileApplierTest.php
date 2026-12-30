<?php

/**
 * Unit tests for ProfileApplier: the chosen profile's redact and keep lists
 * decide which reviewed entities an anonymisation replaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use InvalidArgumentException;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver::class)]
class ProfileApplierTest extends TestCase {

	private const ENTITIES = [
		['text' => 'Jan Jansen', 'entityType' => 'PERSON'],
		['text' => 'NL91ABNA0417164300', 'entityType' => 'IBAN'],
		['text' => 'Gemeente Zuiddrecht', 'entityType' => 'ORGANIZATION'],
		['text' => '111222333', 'entityType' => 'SSN'],
	];

	private function applier(array $profiles): ProfileApplier {
		$source = $this->createMock(RedactionProfileSourceInterface::class);
		$source->method('redactionProfileObjects')->willReturn($profiles);

		return new ProfileApplier($source, new ProfileResolver());
	}

	private function profile(string $slug, array $fields): array {
		$base = ['@self' => ['slug' => $slug, 'uuid' => 'uuid-'.$slug], 'name' => ucfirst($slug), 'layer' => 'local', 'active' => true];

		return array_merge($base, $fields);
	}

	private static function texts(array $applied): array {
		return array_column($applied['entities'], 'text');
	}

	public function testANamedProfileReplacesOnlyItsRedactTypes(): void {
		$applied = $this->applier([$this->profile('finance', ['redact' => ['IBAN'], 'method' => 'mask'])])
			->apply(self::ENTITIES, ['profile' => 'finance']);

		$this->assertSame(['NL91ABNA0417164300'], self::texts($applied));
		$this->assertSame(['slug' => 'finance', 'name' => 'Finance', 'chosenBy' => 'named', 'method' => 'mask', 'maskForms' => []], $applied['profile']);
	}

	public function testAKeepListLeavesItsTypesVisible(): void {
		$applied = $this->applier([$this->profile('openbaar', ['keep' => ['organization', 'PERSON'], 'documentTypes' => ['besluit']])])
			->apply(self::ENTITIES, ['documentType' => 'besluit']);

		$this->assertSame(['NL91ABNA0417164300', '111222333'], self::texts($applied));
		$this->assertSame('documentType', $applied['profile']['chosenBy']);
	}

	public function testABsnInTheProfileCoversADetectedSsn(): void {
		$applied = $this->applier([$this->profile('bsn', ['redact' => ['BSN']])])
			->apply(self::ENTITIES, ['profile' => 'bsn']);

		$this->assertSame(['111222333'], self::texts($applied));
	}

	public function testAnAlwaysRuleMatchIsReplacedWhateverTheProfileKeeps(): void {
		$entities   = self::ENTITIES;
		$entities[] = ['text' => 'Piet Klokkenluider', 'entityType' => 'PERSON', 'policyMatch' => 'uuid-rule-1'];

		$applied = $this->applier([$this->profile('finance', ['redact' => ['IBAN']])])->apply($entities, ['profile' => 'finance']);

		$this->assertSame(['NL91ABNA0417164300', 'Piet Klokkenluider'], self::texts($applied));
	}

	public function testWithoutAChoiceTheEntitiesStandAndTheWooFallbackIsNamed(): void {
		$applied = $this->applier([])->apply(self::ENTITIES, []);

		$this->assertSame(array_column(self::ENTITIES, 'text'), self::texts($applied));
		$this->assertSame(['slug' => 'woo', 'name' => 'Woo', 'chosenBy' => 'woo', 'method' => 'placeholder', 'maskForms' => []], $applied['profile']);
	}

	public function testTheOrganisationDefaultApplies(): void {
		$applied = $this->applier([$this->profile('standaard', ['isDefault' => true, 'keep' => ['ORGANIZATION']])])->apply(self::ENTITIES, []);

		$this->assertSame(['Jan Jansen', 'NL91ABNA0417164300', '111222333'], self::texts($applied));
		$this->assertSame('organisationDefault', $applied['profile']['chosenBy']);
	}

	/**
	 * Scenario "the next besluit is handled like the last": a profile bound to the document type
	 * applies without being named, is recorded, keeps organisations and masks IBANs to their last four.
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#requirement-a-named-profile-is-applied-without-restating-it-chosen-by-request-or-document-type-req-rpd-006
	 *
	 * @return void
	 */
	public function testTheNextBesluitIsHandledLikeTheLast(): void {
		$besluiten = $this->profile(
			slug: 'besluiten-openbaar',
			fields: ['documentTypes' => ['besluit'], 'keep' => ['ORGANIZATION'], 'method' => 'mask', 'maskForms' => ['IBAN' => 'last4']]
		);
		$profiles  = [$besluiten, $this->profile(slug: 'standaard', fields: ['isDefault' => true])];

		$applied = $this->applier(profiles: $profiles)->apply(self::ENTITIES, ['documentType' => 'besluit']);

		$this->assertSame(
			expected: [
				'slug'      => 'besluiten-openbaar',
				'name'      => 'Besluiten-openbaar',
				'chosenBy'  => 'documentType',
				'method'    => 'mask',
				'maskForms' => ['IBAN' => 'last4'],
			],
			actual: $applied['profile']
		);
		$this->assertNotContains(needle: 'Gemeente Zuiddrecht', haystack: self::texts(applied: $applied), message: 'organisations are kept');
		$this->assertContains(needle: 'NL91ABNA0417164300', haystack: self::texts(applied: $applied), message: 'the IBAN is still replaced, by its mask');
	}//end testTheNextBesluitIsHandledLikeTheLast()

	public function testAMaskProfileCarriesItsFormsPerType(): void {
		$forms   = ['iban' => 'last4', 'BSN' => 'last2', 'EMAIL' => ''];
		$finance = $this->profile('finance', ['redact' => ['IBAN'], 'method' => 'mask', 'maskForms' => $forms]);
		$applied = $this->applier([$finance])->apply(self::ENTITIES, ['profile' => 'finance']);

		$this->assertSame(['IBAN' => 'last4', 'SSN' => 'last2'], $applied['profile']['maskForms']);
	}

	public function testAnUnknownProfileIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->applier([$this->profile('finance', ['redact' => ['IBAN']])])->apply(self::ENTITIES, ['profile' => 'nope']);
	}
}
