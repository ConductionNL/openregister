<?php

/**
 * The processing activity mapper against the table the app's migrations create.
 *
 * ProcessingRegisterMappersGoldenTest pins the query shape on a mocked query
 * builder. These tests run the mapper as SQL on the migrated
 * `openregister_verwerkingsactiviteiten` table: insert fills uuid, concept
 * status and stamps and refuses a record without a name, purpose, known legal
 * basis or known status; lookup by id, uuid and code; a reference resolved by
 * code first; the listing in name order narrowed by organisation and status.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\VerwerkingsactiviteitMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[UsesClass(\OCA\OpenRegister\Db\NewRowStamps::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class VerwerkingsactiviteitMapperMigratedTest extends TestCase {

	private VerwerkingsactiviteitMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_verwerkingsactiviteiten']);
		$this->mapper = new VerwerkingsactiviteitMapper(db: $database->idbConnection());
	}//end setUp()

	/**
	 * A processing activity with the required fields.
	 *
	 * @param string      $name         The name.
	 * @param string|null $code         The code, or null.
	 * @param string|null $status       The status, or null.
	 * @param string|null $organisation The organisation, or null.
	 *
	 * @return Verwerkingsactiviteit
	 */
	private static function activity(string $name, ?string $code=null, ?string $status=null, ?string $organisation=null): Verwerkingsactiviteit {
		$activity = new Verwerkingsactiviteit();
		$activity->setName($name);
		$activity->setCode($code);
		$activity->setPurpose('Uitvoering van de Wmo');
		$activity->setLegalBasis('legal_obligation');
		$activity->setStatus($status);
		$activity->setOrganisationId($organisation);

		return $activity;
	}//end activity()

	/**
	 * The names of the given activities, in the order they came back.
	 *
	 * @param Verwerkingsactiviteit[] $activities The activities.
	 *
	 * @return string[]
	 */
	private static function names(array $activities): array {
		return array_map(static fn (Verwerkingsactiviteit $activity): string => (string) $activity->getName(), $activities);
	}//end names()

	/**
	 * Insert fills uuid, concept status and stamps; lookups by id, uuid, code and reference.
	 *
	 * @return void
	 */
	public function testInsertAndLookups(): void {
		$stored = $this->mapper->insert(self::activity(name: 'Wmo-aanvraag', code: 'wmo', status: ''));

		$this->assertSame(36, strlen((string) $stored->getUuid()));
		$this->assertSame('concept', $stored->getStatus());
		$this->assertNotNull($stored->getCreated());

		$this->assertSame('wmo', $this->mapper->find(id: (int) $stored->getId())->getCode());
		$this->assertSame('Wmo-aanvraag', $this->mapper->findByUuid(uuid: (string) $stored->getUuid())?->getName());
		$this->assertSame('Wmo-aanvraag', $this->mapper->findByCode(code: 'wmo')?->getName());
		$this->assertSame('Wmo-aanvraag', $this->mapper->resolveReference(reference: 'wmo')?->getName());
		$this->assertSame('Wmo-aanvraag', $this->mapper->resolveReference(reference: (string) $stored->getUuid())?->getName());
		$this->assertNull($this->mapper->resolveReference(reference: 'none'));
		$this->assertNull($this->mapper->resolveReference(reference: ''));
	}//end testInsertAndLookups()

	/**
	 * An activity with every Art 30 field of the scenario is stored whole, with a generated uuid and both stamps set.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-create-a-processing-activity-with-all-art-30-mandatory-fields
	 *
	 * @return void
	 */
	public function testAnActivityWithAllArticle30FieldsIsStoredWhole(): void {
		$activity = self::activity(name: 'Behandeling bezwaarschrift', status: 'published');
		$activity->setPurpose('Uitvoering wettelijke taak bezwaarschriftprocedure conform Algemene wet bestuursrecht');
		$activity->setDataSubjectCategories(['bezwaarmaker', 'belanghebbenden', 'gemachtigden']);
		$activity->setPersonalDataCategories(['NAW-gegevens', 'BSN', 'contactgegevens']);
		$activity->setRecipients(['behandelend ambtenaar', 'bezwaarschriftencommissie', 'rechtbank (bij beroep)']);
		$activity->setRetentionPeriod('P10Y');
		$activity->setTechnicalMeasures('versleuteling in rust en transit, audit logging');

		$stored = $this->mapper->insert($activity);
		$found  = $this->mapper->findByUuid(uuid: (string) $stored->getUuid());

		$this->assertSame(expected: 36, actual: strlen((string) $found->getUuid()));
		$this->assertSame(expected: ['bezwaarmaker', 'belanghebbenden', 'gemachtigden'], actual: $found->getDataSubjectCategories());
		$this->assertSame(expected: ['NAW-gegevens', 'BSN', 'contactgegevens'], actual: $found->getPersonalDataCategories());
		$this->assertSame(expected: ['behandelend ambtenaar', 'bezwaarschriftencommissie', 'rechtbank (bij beroep)'], actual: $found->getRecipients());
		$this->assertSame(expected: 'P10Y', actual: $found->getRetentionPeriod());
		$this->assertSame(expected: 'versleuteling in rust en transit, audit logging', actual: $found->getTechnicalMeasures());
		$this->assertSame(expected: 'published', actual: $found->getStatus());
		$this->assertNotNull($found->getCreated());
		$this->assertNotNull($found->getUpdated());
	}//end testAnActivityWithAllArticle30FieldsIsStoredWhole()

	/**
	 * The listing in name order, narrowed by organisation and status; blank filters are ignored.
	 *
	 * @return void
	 */
	public function testFindAll(): void {
		$this->mapper->insert(self::activity(name: 'Parkeren', status: 'published', organisation: 'org-1'));
		$this->mapper->insert(self::activity(name: 'Bijstand', status: 'concept', organisation: 'org-1'));
		$this->mapper->insert(self::activity(name: 'Afval', status: 'published', organisation: 'org-2'));

		$this->assertSame(['Afval', 'Bijstand', 'Parkeren'], self::names($this->mapper->findAll()));
		$this->assertSame(['Bijstand', 'Parkeren'], self::names($this->mapper->findAll(organisationId: 'org-1')));
		$this->assertSame(['Parkeren'], self::names($this->mapper->findAll(organisationId: 'org-1', status: 'published')));
		$this->assertSame(['Afval', 'Bijstand', 'Parkeren'], self::names($this->mapper->findAll(organisationId: '', status: '')));
	}//end testFindAll()

	/**
	 * Update keeps validating and stamps the update time.
	 *
	 * @return void
	 */
	public function testUpdateStampsAndValidates(): void {
		$stored = $this->mapper->insert(self::activity(name: 'Wmo-aanvraag'));
		$stored->setStatus('published');
		$stored->setUpdated(null);
		$this->mapper->update($stored);
		$this->assertNotNull($this->mapper->find(id: (int) $stored->getId())->getUpdated());

		$stored->setStatus('gone');
		$this->expectException(InvalidArgumentException::class);
		$this->mapper->update($stored);
	}//end testUpdateStampsAndValidates()

	/**
	 * Archiving an activity keeps it in the register with status archived, still found by id and in the listing.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-deactivate-a-processing-activity
	 *
	 * @return void
	 */
	public function testAnArchivedActivityStaysInTheRegister(): void {
		$stored = $this->mapper->insert(self::activity(name: 'Papieren correspondentie archivering', status: 'published'));
		$stored->setStatus('archived');
		$this->mapper->update($stored);

		$expected = ['Papieren correspondentie archivering'];

		$this->assertSame(expected: 'archived', actual: $this->mapper->find(id: (int) $stored->getId())->getStatus());
		$this->assertSame(expected: $expected, actual: self::names(activities: $this->mapper->findAll(organisationId: '', status: 'archived')));
		$this->assertSame(expected: $expected, actual: self::names(activities: $this->mapper->findAll(organisationId: '', status: '')));
		$this->assertSame(expected: [], actual: self::names(activities: $this->mapper->findAll(organisationId: '', status: 'published')));
	}//end testAnArchivedActivityStaysInTheRegister()

	/**
	 * Each missing or unknown required field is refused before anything is written.
	 *
	 * @return void
	 */
	public function testInsertRefusesInvalidRecords(): void {
		$cases = [
			'name'        => static fn (Verwerkingsactiviteit $a) => $a->setName(' '),
			'purpose'     => static fn (Verwerkingsactiviteit $a) => $a->setPurpose(null),
			'legal basis' => static fn (Verwerkingsactiviteit $a) => $a->setLegalBasis('whim'),
			'status'      => static fn (Verwerkingsactiviteit $a) => $a->setStatus('gone'),
		];
		foreach ($cases as $field => $break) {
			$activity = self::activity(name: 'Wmo-aanvraag');
			$break($activity);
			try {
				$this->mapper->insert($activity);
				$this->fail('An activity without a valid ' . $field . ' was stored.');
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}

		$this->assertSame([], $this->mapper->findAll());
	}//end testInsertRefusesInvalidRecords()

	/**
	 * A missing name or purpose is refused with the Art 30 sub-paragraph that requires it, and nothing is stored.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-reject-processing-activity-without-mandatory-fields
	 *
	 * @return void
	 */
	public function testAMissingNameOrPurposeIsRefusedNamingTheArt30Subparagraph(): void {
		$withoutPurpose = self::activity(name: 'Wmo-aanvraag');
		$withoutPurpose->setPurpose(null);
		$withoutName = self::activity(name: 'Wmo-aanvraag');
		$withoutName->setName('');

		foreach ([[$withoutPurpose, 'purpose', 'Art 30 §1(b)'], [$withoutName, 'name', 'Art 30 §1(a)']] as [$activity, $field, $article]) {
			try {
				$this->mapper->insert($activity);
				$this->fail(message: 'An activity without a ' . $field . ' was stored.');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: $field, haystack: $e->getMessage());
				$this->assertStringContainsString(needle: $article, haystack: $e->getMessage());
			}
		}

		$this->assertSame(expected: [], actual: $this->mapper->findAll());
	}//end testAMissingNameOrPurposeIsRefusedNamingTheArt30Subparagraph()

	/**
	 * A legal basis outside Art 6 is refused naming the field and listing all six permitted grounds.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-legal-basis-outside-the-art-6-grounds-is-rejected
	 *
	 * @return void
	 */
	public function testALegalBasisOutsideArticleSixIsRefusedListingTheSixGrounds(): void {
		$activity = self::activity(name: 'Wmo-aanvraag');
		$activity->setLegalBasis('because-we-want-to');

		try {
			$this->mapper->insert($activity);
			$this->fail('A legal basis outside Art 6 was stored.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('legalBasis', $e->getMessage());
			$this->assertStringContainsString('because-we-want-to', $e->getMessage());
			foreach (['consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interest'] as $ground) {
				$this->assertStringContainsString($ground, $e->getMessage());
			}
		}

		$this->assertSame([], $this->mapper->findAll());
	}//end testALegalBasisOutsideArticleSixIsRefusedListingTheSixGrounds()

	/**
	 * OR-PA-1: special categories need their Art 9 basis, legitimate interest its assessment;
	 * with them the activity is stored and reads back with both.
	 *
	 * @return void
	 */
	public function testBasisDocumentsAreRequiredAndStored(): void {
		$special = self::activity(name: 'Jeugdhulp');
		$special->setSpecialCategories(true);
		$special->setSpecialCategoriesBasis(' ');
		try {
			$this->mapper->insert($special);
			$this->fail('Special-category processing without an Art 9 basis was stored.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('specialCategoriesBasis', $e->getMessage());
		}

		$interest = self::activity(name: 'Nieuwsbrief');
		$interest->setLegalBasis('legitimate_interest');
		try {
			$this->mapper->insert($interest);
			$this->fail('A legitimate-interest activity without an assessment was stored.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('legitimateInterestAssessment', $e->getMessage());
		}

		$this->assertSame([], $this->mapper->findAll());

		$special->setSpecialCategoriesBasis('Art 9(2)(h): zorg en sociale bescherming');
		$interest->setLegitimateInterestAssessment('Belangenafweging 2026-12, opt-out per bericht');
		$storedSpecial  = $this->mapper->find(id: (int) $this->mapper->insert($special)->getId());
		$storedInterest = $this->mapper->find(id: (int) $this->mapper->insert($interest)->getId());
		$this->assertTrue($storedSpecial->getSpecialCategories());
		$this->assertSame('Art 9(2)(h): zorg en sociale bescherming', $storedSpecial->getSpecialCategoriesBasis());
		$this->assertSame('Belangenafweging 2026-12, opt-out per bericht', $storedInterest->getLegitimateInterestAssessment());
		$this->assertFalse((bool) $this->mapper->insert(self::activity(name: 'Wmo-aanvraag'))->getSpecialCategories());

		$storedInterest->setLegitimateInterestAssessment(null);
		$this->expectException(InvalidArgumentException::class);
		$this->mapper->update($storedInterest);
	}//end testBasisDocumentsAreRequiredAndStored()
}//end class
