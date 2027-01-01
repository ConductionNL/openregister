<?php

/**
 * BulkTranslationService with a glossary-checking provider: a missed term is a
 * draft, an encrypted property is never sent, and the identity binding answers
 * when nothing is enabled.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Service\BulkTranslationService;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use OCA\OpenRegister\Service\Translation\DetailedTranslationProviderInterface;
use OCA\OpenRegister\Service\Translation\IdentityTranslationProvider;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use OCA\OpenRegister\Service\Translation\TranslationOutcome;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use OCA\OpenRegister\Service\TranslationStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\BulkTranslationService::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Db\TranslationSlot::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectTranslationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyTranslation::class)]
#[UsesClass(\OCA\OpenRegister\Service\TranslationStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Translation\IdentityTranslationProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Translation\LanguagePair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Translation\TranslationOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Db\Translation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
class BulkTranslationServiceGlossaryTest extends TestCase {

	/**
	 * Every sidecar write, as [property, language, value, status, translator].
	 *
	 * @var list<list<string|null>>
	 */
	private array $upserts = [];

	/**
	 * Every text the provider was asked to translate, with the register it was given.
	 *
	 * @var list<array{0: string, 1: string|null}>
	 */
	private array $asked = [];

	/**
	 * The service over a schema whose `toelichting` is encrypted at rest.
	 */
	private function service(TranslationProviderInterface $provider): BulkTranslationService {
		$mapper = $this->createMock(TranslationMapper::class);
		$mapper->method('upsert')->willReturnCallback(
			function (TranslationSlot $slot, TranslationEdit $edit): Translation {
				$this->upserts[] = [$slot->property, $slot->language, $edit->value, $edit->status, $edit->translator];
				return new Translation();
			}
		);

		$handler = $this->createMock(ObjectReaderInterface::class);
		$handler->method('translatableProperties')->willReturn(['omschrijving', 'toelichting', 'naam']);

		$schema = new Schema();
		$schema->setProperties(
			[
				'omschrijving' => ['type' => 'string'],
				'toelichting' => ['type' => 'string', 'x-openregister-encrypted' => true],
				'naam' => ['type' => 'string'],
			]
		);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		return new BulkTranslationService($provider, new TranslationStores($mapper, $handler), $schemaMapper, $this->createMock(LoggerInterface::class));
	}

	private function request(): ObjectTranslationRequest {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema('persoon');
		$object->setRegister('zaken');
		$object->setObject(
			[
				'omschrijving' => ['nl' => 'Aanvraag omgevingsvergunning voor een dakkapel'],
				'toelichting' => ['nl' => 'Vertrouwelijke toelichting'],
				'naam' => ['nl' => 'Dakkapel'],
			]
		);

		return new ObjectTranslationRequest($object, 'nl', 'en');
	}

	/**
	 * A detailed provider that answers per source text.
	 *
	 * @param array<string, TranslationOutcome|null> $answers The outcome per source text.
	 */
	private function detailedProvider(array $answers): DetailedTranslationProviderInterface {
		$provider = $this->createMock(DetailedTranslationProviderInterface::class);
		$provider->method('getIdentifier')->willReturn('taskprocessing');
		$provider->expects($this->never())->method('translate');
		$provider->method('translateDetailed')->willReturnCallback(
			function (string $text, LanguagePair $pair, ?string $register=null) use ($answers): ?TranslationOutcome {
				$this->assertSame(['nl', 'en'], [$pair->fromLong, $pair->toLong]);
				$this->asked[] = [$text, $register];
				return $answers[$text] ?? null;
			}
		);

		return $provider;
	}

	/**
	 * A translation that misses a glossary term is stored as a draft for a person, naming the term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-a-missed-term-goes-to-a-person
	 */
	public function testAMissedGlossaryTermIsStoredAsADraftAndNamed(): void {
		$provider = $this->detailedProvider(
			[
				'Aanvraag omgevingsvergunning voor een dakkapel' => new TranslationOutcome('Application for a building permit for a dormer', ['omgevingsvergunning']),
				'Dakkapel' => new TranslationOutcome('Dormer'),
			]
		);

		$result = $this->service($provider)->translate($this->request());

		$this->assertSame(
			[
				'translated' => ['omschrijving' => 'Application for a building permit for a dormer', 'naam' => 'Dormer'],
				'skipped' => ['omschrijving' => 'glossary-terms-missing: omgevingsvergunning', 'toelichting' => 'encrypted-at-rest'],
			],
			$result
		);
		$this->assertSame(
			[
				['omschrijving', 'en', 'Application for a building permit for a dormer', 'draft', 'provider:taskprocessing'],
				['naam', 'en', 'Dormer', 'machine_translated', 'provider:taskprocessing'],
			],
			$this->upserts
		);
	}

	/**
	 * An encrypted property is never sent to the provider, and the register is passed on with every request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-an-encrypted-field-stays-home
	 */
	public function testAnEncryptedPropertyIsNeverSentAndTheRegisterIsPassedOn(): void {
		$provider = $this->detailedProvider(
			[
				'Aanvraag omgevingsvergunning voor een dakkapel' => new TranslationOutcome('Application for an environmental permit for a dormer'),
				'Dakkapel' => new TranslationOutcome('Dormer'),
			]
		);

		$result = $this->service($provider)->translate($this->request());

		$this->assertSame(
			[['Aanvraag omgevingsvergunning voor een dakkapel', 'zaken'], ['Dakkapel', 'zaken']],
			$this->asked
		);
		$this->assertSame(['toelichting' => 'encrypted-at-rest'], $result['skipped']);
		$this->assertSame(['machine_translated', 'machine_translated'], array_column($this->upserts, 3));
	}

	public function testAnEncryptedPropertyIsSkippedEvenWhenAskedForByName(): void {
		$provider = $this->detailedProvider([]);

		$result = $this->service($provider)->translate($this->request(), ['toelichting']);

		$this->assertSame(['translated' => [], 'skipped' => ['toelichting' => 'encrypted-at-rest']], $result);
		$this->assertSame([], $this->asked);
		$this->assertSame([], $this->upserts);
	}

	public function testNoOutcomeIsAnEmptyAnswer(): void {
		$result = $this->service($this->detailedProvider([]))->translate($this->request(), ['naam']);

		$this->assertSame(['translated' => [], 'skipped' => ['naam' => 'provider-returned-empty']], $result);
		$this->assertSame([], $this->upserts);
	}

	public function testThePlainIdentityProviderStillFillsSlotsAsMachineTranslated(): void {
		$result = $this->service(new IdentityTranslationProvider())->translate($this->request());

		$this->assertSame(['omschrijving' => 'Aanvraag omgevingsvergunning voor een dakkapel', 'naam' => 'Dakkapel'], $result['translated']);
		$this->assertSame(['toelichting' => 'encrypted-at-rest'], $result['skipped']);
		$this->assertSame(['machine_translated', 'machine_translated'], array_column($this->upserts, 3));
		$this->assertSame(['provider:identity', 'provider:identity'], array_column($this->upserts, 4));
	}

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-provider-strategy-contract
	 */
	public function testAPlainProviderAnsweringNullIsAnEmptyAnswer(): void {
		$provider = $this->createMock(TranslationProviderInterface::class);
		$provider->method('getIdentifier')->willReturn('plain');
		$provider->method('translate')->willReturn(null);

		$result = $this->service($provider)->translate($this->request(), ['naam']);

		$this->assertSame(['translated' => [], 'skipped' => ['naam' => 'provider-returned-empty']], $result);
		$this->assertSame([], $this->upserts, 'a null answer is a skip and is never persisted');
	}
}
