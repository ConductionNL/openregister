<?php

/**
 * OpenRegister Property Translator
 *
 * The provider step of the bulk translation: asks the translation provider for
 * one property's source value and mirrors a usable answer into the sidecar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\TranslationStatus;
use OCA\OpenRegister\Service\Translation\DetailedTranslationProviderInterface;
use OCA\OpenRegister\Service\Translation\TranslationOutcome;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use Psr\Log\LoggerInterface;

/**
 * Translates one property through the provider and mirrors the answer.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class PropertyTranslator {

	/**
	 * Constructor.
	 *
	 * @param TranslationProviderInterface $provider The translation provider.
	 * @param TranslationStores            $stores   The translation mapper and object reader.
	 * @param LoggerInterface              $logger   The logger.
	 */
	public function __construct(
		private readonly TranslationProviderInterface $provider,
		private readonly TranslationStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ask the provider to translate a property's source value, and mirror a usable answer into the sidecar.
	 *
	 * @param PropertyTranslation $translation The object, the languages and the property.
	 * @param string              $sourceValue The text in the source language.
	 *
	 * @return array{translated: bool, text: string, draft?: string} The translation and, for a
	 *                                                            glossary miss, the reason it is a draft.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public function translate(PropertyTranslation $translation, string $sourceValue): array {
		try {
			$outcome = $this->askProvider(translation: $translation, sourceValue: $sourceValue);
		} catch (\Throwable $e) {
			$this->logProviderFailure(translation: $translation, error: $e);
			return ['translated' => false, 'text' => 'provider-error: ' . $e->getMessage()];
		}

		if ($outcome === null || $this->isText(value: $outcome->text) === false) {
			return ['translated' => false, 'text' => 'provider-returned-empty'];
		}

		$this->mirrorTranslation(translation: $translation, value: $outcome->text, status: self::statusOf(outcome: $outcome));
		return ['translated' => true, 'text' => $outcome->text, 'draft' => $outcome->reason()];
	}//end translate()

	/**
	 * The status a usable answer is stored with: a draft when it missed a glossary term.
	 *
	 * @param TranslationOutcome $outcome The provider's answer.
	 *
	 * @return string A TranslationStatus value.
	 */
	private static function statusOf(TranslationOutcome $outcome): string {
		if ($outcome->keptTheGlossary() === false) {
			return TranslationStatus::DRAFT;
		}

		return TranslationStatus::MACHINE_TRANSLATED;
	}//end statusOf()

	/**
	 * The provider's answer: with the glossary terms it missed when the provider reports them.
	 *
	 * @param PropertyTranslation $translation The object, the languages and the property.
	 * @param string              $sourceValue The text in the source language.
	 *
	 * @return TranslationOutcome|null Null when the provider gives no text.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	private function askProvider(PropertyTranslation $translation, string $sourceValue): ?TranslationOutcome {
		if ($this->provider instanceof DetailedTranslationProviderInterface) {
			return $this->provider->translateDetailed(
				text: $sourceValue,
				pair: $translation->languages(),
				register: $translation->request->object->getRegister()
			);
		}

		$text = $this->provider->translate($sourceValue, $translation->languages());
		if ($text === null) {
			return null;
		}

		return new TranslationOutcome(text: $text);
	}//end askProvider()

	/**
	 * Log a provider that failed to translate a property.
	 *
	 * @param PropertyTranslation $translation The object, the languages and the property.
	 * @param \Throwable          $error       The provider's failure.
	 *
	 * @return void
	 */
	private function logProviderFailure(PropertyTranslation $translation, \Throwable $error): void {
		$this->logger->warning(
			sprintf(
				'[BulkTranslationService] provider %s failed for %s/%s -> %s: %s',
				$this->provider->getIdentifier(),
				$translation->request->object->getUuid(),
				$translation->property,
				$translation->request->toLong,
				$error->getMessage()
			)
		);
	}//end logProviderFailure()

	/**
	 * Write a machine translation into the sidecar, so search and completeness queries see it
	 * before the caller persists the object. A failure is logged, not thrown.
	 *
	 * @param PropertyTranslation $translation The object, the languages and the property.
	 * @param string              $value       The translated value.
	 * @param string              $status      The slot status: machine_translated, or draft for a glossary miss.
	 *
	 * @return void
	 */
	private function mirrorTranslation(PropertyTranslation $translation, string $value, string $status=TranslationStatus::MACHINE_TRANSLATED): void {
		try {
			$this->stores->translationMapper->upsert(
				slot: $translation->targetSlot(),
				edit: new TranslationEdit(
					value: $value,
					status: $status,
					translator: 'provider:' . $this->provider->getIdentifier()
				)
			);
		} catch (\Throwable $e) {
			$this->logMirrorFailure(translation: $translation, error: $e);
		}
	}//end mirrorTranslation()

	/**
	 * Log a sidecar write that failed; the translation itself still counts.
	 *
	 * @param PropertyTranslation $translation The object, the languages and the property.
	 * @param \Throwable          $error       The write's failure.
	 *
	 * @return void
	 */
	private function logMirrorFailure(PropertyTranslation $translation, \Throwable $error): void {
		$this->logger->warning(
			sprintf(
				'[BulkTranslationService] sidecar upsert failed for %s/%s/%s: %s',
				$translation->request->object->getUuid(),
				$translation->property,
				$translation->request->toLong,
				$error->getMessage()
			)
		);
	}//end logMirrorFailure()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isText(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isText()
}//end class
