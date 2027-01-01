<?php

/**
 * OpenRegister BulkTranslationService
 *
 * Fills missing translation slots on register objects via a configured
 * `TranslationProviderInterface`. The service writes:
 *   1. The resulting translation onto the object's JSONB property
 *      (preserves the source-of-truth contract; sidecar projection
 *      rebuilds from there on the next save).
 *   2. The translation slot in the sidecar with status
 *      `machine_translated` and `translator = "provider:{identifier}"`.
 *
 * The actual saveObject path is left to the caller — this service is
 * a pure translation step that returns the patch the caller applies.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Kernel\Contracts\Core\BulkTranslationServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Translation\DetailedTranslationProviderInterface;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use OCA\OpenRegister\Service\Translation\TranslationOutcome;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use Psr\Log\LoggerInterface;

class BulkTranslationService implements BulkTranslationServiceInterface {

	/**
	 * Asks the provider for one property and mirrors the answer into the sidecar.
	 *
	 * @var PropertyTranslator
	 */
	private readonly PropertyTranslator $translator;

	/**
	 * Constructor.
	 *
	 * @param TranslationProviderInterface $provider     The translation provider.
	 * @param TranslationStores            $stores       The translation mapper and object reader.
	 * @param SchemaMapperInterface        $schemaMapper The schema mapper.
	 * @param LoggerInterface              $logger       The logger.
	 */
	public function __construct(
		TranslationProviderInterface $provider,
		private readonly TranslationStores $stores,
		private readonly SchemaMapperInterface $schemaMapper,
		LoggerInterface $logger,
	) {
		$this->translator = new PropertyTranslator(provider: $provider, stores: $stores, logger: $logger);
	}//end __construct()

	/**
	 * Translate one object's translatable properties from one language to another.
	 *
	 * @param ObjectTranslationRequest $request    The object and the source and target language.
	 * @param array|null               $properties Optional whitelist of property names; null means all translatable ones.
	 *
	 * @return array{skipped: array<string, string>, translated: array<string, string>} What was translated and what was skipped, with why.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	#[\Override]
	public function translate(ObjectTranslationRequest $request, ?array $properties = null): array {
		if ($request->fromLong === $request->toLong) {
			return ['translated' => [], 'skipped' => ['_global' => 'fromLang === toLang']];
		}

		$schema = $this->loadSchema(object: $request->object);
		$translatableProps = $this->translatablePropertiesOf(schema: $schema);
		if (is_string($translatableProps) === true) {
			return ['translated' => [], 'skipped' => ['_global' => $translatableProps]];
		}

		$selected = $this->selectedProperties(translatable: $translatableProps, whitelist: $properties);

		return $this->translateProperties(
			request: $request,
			plan: $this->encryptionPlan(properties: $selected, encrypted: ($schema?->getEncryptedProperties() ?? []))
		);
	}//end translate()

	/**
	 * The translatable properties of the object's schema, or why there are none.
	 *
	 * @param Schema|null $schema The object's schema, null when it could not be resolved.
	 *
	 * @return array<int|string,string>|string The properties; the skip reason when the
	 *                                         schema cannot be resolved or has none.
	 */
	private function translatablePropertiesOf(?Schema $schema): array|string {
		if ($schema === null) {
			return 'schema-not-resolvable';
		}

		$translatableProps = $this->stores->objectReader->translatableProperties(schema: $schema);
		if (count($translatableProps) === 0) {
			return 'no-translatable-properties';
		}

		return $translatableProps;
	}//end translatablePropertiesOf()

	/**
	 * The translatable properties, narrowed to the whitelist when one is given, in schema order.
	 *
	 * @param array<int|string,string> $translatable The schema's translatable properties.
	 * @param array<int,string>|null   $whitelist    Property names to limit to, or null for all.
	 *
	 * @return array<int|string,string>
	 */
	private function selectedProperties(array $translatable, ?array $whitelist): array {
		if ($whitelist === null) {
			return $translatable;
		}

		return array_filter(
			$translatable,
			static fn (mixed $property): bool => in_array($property, $whitelist, true) === true
		);
	}//end selectedProperties()

	/**
	 * The properties to translate, in their order, each with whether the schema encrypts it at rest.
	 *
	 * @param array<int|string,string> $properties The properties to translate.
	 * @param array<int,string>        $encrypted  The schema's properties encrypted at rest.
	 *
	 * @return array<string,bool> Property name to whether it is encrypted at rest.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	private function encryptionPlan(array $properties, array $encrypted): array {
		$plan = [];
		foreach ($properties as $property) {
			$plan[$property] = in_array($property, $encrypted, true);
		}

		return $plan;
	}//end encryptionPlan()

	/**
	 * Translate each property, collecting the translated texts and the skip reasons.
	 *
	 * A property encrypted at rest is never sent to a provider. A translation that
	 * missed a glossary term is translated, stored as a draft, and its reason is
	 * listed under the property in `skipped` too.
	 *
	 * @param ObjectTranslationRequest $request The object and language pair.
	 * @param array<string,bool>       $plan    The properties to translate, in order, each with whether it is encrypted at rest.
	 *
	 * @return array{translated: array<string,string>, skipped: array<string,string>}
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	private function translateProperties(ObjectTranslationRequest $request, array $plan): array {
		$result = ['translated' => [], 'skipped' => []];
		foreach ($plan as $property => $encrypted) {
			if ($encrypted === true) {
				$result['skipped'][$property] = 'encrypted-at-rest';
				continue;
			}

			$outcome = $this->propertyOutcome(request: $request, property: (string) $property);
			foreach ($outcome as $list => $text) {
				$result[$list][$property] = $text;
			}
		}

		return $result;
	}//end translateProperties()

	/**
	 * Translate one property and say where its result goes: the translated text under
	 * `translated`, and a glossary draft reason or a skip reason under `skipped`.
	 *
	 * @param ObjectTranslationRequest $request  The object and language pair.
	 * @param string                   $property The property name.
	 *
	 * @return array{translated?: string, skipped?: string} The entries for this property.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	private function propertyOutcome(ObjectTranslationRequest $request, string $property): array {
		$value = $this->translateProperty(request: $request, property: $property);
		if ($value['translated'] === false) {
			return ['skipped' => $value['text']];
		}

		$outcome = ['translated' => $value['text']];
		if (($value['draft'] ?? '') !== '') {
			$outcome['skipped'] = $value['draft'];
		}

		return $outcome;
	}//end propertyOutcome()

	/**
	 * Translate one property into its target-language slot and mirror it into the sidecar.
	 *
	 * A missing source value, a filled target slot (whatever its status: promotion is the
	 * operator's job), a provider failure or an empty answer skips the property.
	 *
	 * @param ObjectTranslationRequest $request  The object and languages.
	 * @param string                   $property The property name.
	 *
	 * @return array{translated: bool, text: string, draft?: string} The translation, or the reason it was skipped.
	 */
	private function translateProperty(ObjectTranslationRequest $request, string $property): array {
		$existing = $request->data[$property] ?? null;
		$sourceValue = $this->sourceValue(existing: $existing, fromLong: $request->fromLong);
		if ($this->isText(value: $sourceValue) === false) {
			return ['translated' => false, 'text' => 'no-source-value'];
		}

		if ($this->targetSlotFilled(existing: $existing, toLong: $request->toLong) === true) {
			return ['translated' => false, 'text' => 'target-slot-already-filled'];
		}

		return $this->translator->translate(translation: new PropertyTranslation(request: $request, property: $property), sourceValue: $sourceValue);
	}//end translateProperty()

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

	/**
	 * The source-language value of a property: its `fromLong` slot, or a plain string as legacy
	 * single-language Dutch.
	 *
	 * @param mixed  $existing The property's stored value.
	 * @param string $fromLong Source language code.
	 *
	 * @return mixed The source value, null when there is none.
	 */
	private function sourceValue(mixed $existing, string $fromLong): mixed {
		if (is_array($existing) === true && isset($existing[$fromLong]) === true) {
			return $existing[$fromLong];
		}

		if (is_string($existing) === true && $fromLong === 'nl') {
			return $existing;
		}

		return null;
	}//end sourceValue()

	/**
	 * Whether a property already holds a non-empty target-language value.
	 *
	 * @param mixed  $existing The property's stored value.
	 * @param string $toLong   Target language code.
	 *
	 * @return bool True when the target slot is filled.
	 */
	private function targetSlotFilled(mixed $existing, string $toLong): bool {
		return is_array($existing) === true
			&& isset($existing[$toLong]) === true
			&& is_string($existing[$toLong]) === true
			&& $existing[$toLong] !== '';
	}//end targetSlotFilled()

	/**
	 * Resolve a schema entity from an object's schema reference.
	 *
	 * @param ObjectEntity $object The object whose schema reference should be resolved.
	 *
	 * @return Schema|null The resolved schema, or null when not resolvable.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$ref = $object->getSchema();
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($ref, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end loadSchema()
}//end class
