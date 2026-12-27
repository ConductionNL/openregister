<?php

/**
 * Glossary scenarios end to end: bulk translation through the Task Processing provider
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\BulkTranslationService;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use OCA\OpenRegister\Service\Translation\GlossaryService;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use OCA\OpenRegister\Service\Translation\TaskProcessingTranslationProvider;
use OCA\OpenRegister\Service\TranslationStores;
use OCP\IUser;
use OCP\IUserSession;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A record translated by an administrator runs through the real bulk service
 * and the real Task Processing provider; only Nextcloud's task manager (the
 * model), the glossary store and the sidecar store are stand-ins.
 */
class BulkTranslationGlossaryScenarioTest extends TestCase {

	/**
	 * Every sidecar write, as [property, language, value, status, translator].
	 *
	 * @var list<list<string|null>>
	 */
	private array $upserts = [];

	/**
	 * Every prompt the model was given.
	 *
	 * @var list<string>
	 */
	private array $prompts = [];

	/**
	 * Translate one `omschrijving` with the given glossary and model answer.
	 *
	 * @param string                           $text     The Dutch source text.
	 * @param string                           $target   The target language.
	 * @param array<int, array<string, mixed>> $glossary The glossary entries that match the text.
	 * @param string                           $answer   What the model answers.
	 *
	 * @return array<string, mixed> The bulk result.
	 */
	private function translate(string $text, string $target, array $glossary, string $answer): array {
		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willReturn(['core:text2text', 'core:text2text:translate']);
		$manager->method('runTask')->willReturnCallback(
			function (Task $task) use ($answer): Task {
				$this->prompts[] = $task->getInput()['input'];
				$task->setOutput(['output' => $answer]);
				return $task;
			}
		);

		$glossaryService = $this->createMock(GlossaryService::class);
		$glossaryService->method('entriesFor')->willReturnCallback(
			fn (string $asked, LanguagePair $pair): array => ($asked === $text && $pair->toLong === $target) ? $glossary : []
		);
		$glossaryService->method('styleGuideFor')->willReturn(null);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$provider = new TaskProcessingTranslationProvider($manager, $glossaryService, $session, $this->createMock(LoggerInterface::class));

		$mapper = $this->createMock(TranslationMapper::class);
		$mapper->method('upsert')->willReturnCallback(
			function (TranslationSlot $slot, TranslationEdit $edit): Translation {
				$this->upserts[] = [$slot->property, $slot->language, $edit->value, $edit->status, $edit->translator];
				return new Translation();
			}
		);
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->method('translatableProperties')->willReturn(['omschrijving']);

		$schema = new Schema();
		$schema->setProperties(['omschrijving' => ['type' => 'string']]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema('aanvraag');
		$object->setRegister('zaken');
		$object->setObject(['omschrijving' => ['nl' => $text]]);

		$service = new BulkTranslationService($provider, new TranslationStores($mapper, $reader), $schemaMapper, $this->createMock(LoggerInterface::class));

		return $service->translate(new ObjectTranslationRequest($object, 'nl', $target));
	}//end translate()

	/**
	 * The agreed term goes into the prompt, and the answer that uses it is
	 * stored in the en slot as machine_translated.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-an-agreed-term-is-used
	 *
	 * @return void
	 */
	public function testAnAgreedTermIsUsed(): void {
		$result = $this->translate(
			text: 'Aanvraag omgevingsvergunning voor een dakkapel',
			target: 'en',
			glossary: [['term' => 'omgevingsvergunning', 'translation' => 'environmental permit', 'doNotTranslate' => false, 'caseSensitive' => false, 'register' => '']],
			answer: 'Application for an environmental permit for a dormer'
		);

		$this->assertStringContainsString('Use exactly these translations for these terms: "omgevingsvergunning" -> "environmental permit".', $this->prompts[0]);
		$this->assertSame(['omschrijving' => 'Application for an environmental permit for a dormer'], $result['translated']);
		$this->assertArrayNotHasKey('omschrijving', $result['skipped'] ?? []);
		$this->assertSame(
			[['omschrijving', 'en', 'Application for an environmental permit for a dormer', 'machine_translated', 'provider:taskprocessing']],
			$this->upserts
		);
	}//end testAnAgreedTermIsUsed()

	/**
	 * A do-not-translate name is put on the leave-alone list, and the de slot
	 * keeps it unchanged.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-a-name-is-left-alone
	 *
	 * @return void
	 */
	public function testANameIsLeftAlone(): void {
		$result = $this->translate(
			text: 'Inloggen met DigiD',
			target: 'de',
			glossary: [['term' => 'DigiD', 'translation' => '', 'doNotTranslate' => true, 'caseSensitive' => true, 'register' => '']],
			answer: 'Anmelden mit DigiD'
		);

		$this->assertStringContainsString('Leave these terms untranslated: "DigiD".', $this->prompts[0]);
		$this->assertSame([['omschrijving', 'de', 'Anmelden mit DigiD', 'machine_translated', 'provider:taskprocessing']], $this->upserts);
		$this->assertStringContainsString('DigiD', $result['translated']['omschrijving']);
	}//end testANameIsLeftAlone()
}//end class
