<?php

/**
 * PersonDetectionLookups
 *
 * The person register lookup and the capacity suggestion for the persons a
 * chunk's detection found.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\CapacitySuggester;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterMatcher;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterRun;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSettings;
use Psr\Log\LoggerInterface;

/**
 * Looks up the persons a detection found.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class PersonDetectionLookups implements EntityVocabulary {

	/**
	 * The officials directory the capacity suggestion reads, when configured.
	 *
	 * @var OfficialsDirectory|null
	 */
	private readonly ?OfficialsDirectory $officials;

	/**
	 * The persons register matcher, when configured.
	 *
	 * @var PersonRegisterMatcher|null
	 */
	private readonly ?PersonRegisterMatcher $personRegisters;

	/**
	 * Constructor.
	 *
	 * @param RedactionSettingsInterface|null $fileSettings The organisation's redaction settings, when configured.
	 * @param EntityRecognitionPeople         $people       The officials directory and the person register matcher.
	 * @param LoggerInterface                 $logger       Logger.
	 */
	public function __construct(
		private readonly ?RedactionSettingsInterface $fileSettings,
		EntityRecognitionPeople $people,
		private readonly LoggerInterface $logger,
	) {
		$this->officials       = $people->officials;
		$this->personRegisters = $people->personRegisters;
	}//end __construct()

	/**
	 * The persons and place registers for one batch of detections, read once;
	 * a run that changes nothing when no person was detected or no register is configured.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return PersonRegisterRun
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function registerRun(array $detectedEntities): PersonRegisterRun {
		if ($this->personRegisters === null || $this->fileSettings === null || $this->hasPerson(detectedEntities: $detectedEntities) === false) {
			return PersonRegisterRun::notConfigured();
		}

		return $this->personRegisters->run(
			persons: new PersonRegisterSettings(
				personRegister: $this->fileSettings->personRegister(),
				boost: $this->fileSettings->personRegisterBoost()
			),
			placeRegister: $this->fileSettings->placeRegister()
		);
	}//end registerRun()

	/**
	 * Record a run's persons register, purpose and number of lookups (REQ-DKP-003).
	 *
	 * @param PersonRegisterRun $run  The run.
	 * @param ChunkEntityScan   $scan The chunk scanned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function logRegisterRun(PersonRegisterRun $run, ChunkEntityScan $scan): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Persons register lookup',
			context: ['chunk_id' => $scan->chunk->getId(), 'method' => $scan->method] + $run->summary()
		);
	}//end logRegisterRun()

	/**
	 * Whether a batch of detections holds a PERSON.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return boolean
	 */
	private function hasPerson(array $detectedEntities): bool {
		foreach ($detectedEntities as $detected) {
			if (($detected['type'] ?? null) === self::ENTITY_TYPE_PERSON) {
				return true;
			}
		}

		return false;
	}//end hasPerson()

	/**
	 * The capacity policy and the officials for one batch of detections, read once; null when no person was detected.
	 *
	 * @param array $detectedEntities The detected entities.
	 *
	 * @return array{policy: CapacityPolicy, officials: list<array<string, string>>}|null
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function capacityRun(array $detectedEntities): ?array {
		if ($this->hasPerson(detectedEntities: $detectedEntities) === false) {
			return null;
		}

		$policy = CapacityPolicy::fromStored(stored: null);
		$source = null;
		if ($this->fileSettings !== null) {
			$policy = $this->fileSettings->capacityPolicy();
			$source = $this->fileSettings->officialsSource();
		}

		return ['policy' => $policy, 'officials' => $this->officialsOf(source: $source)];
	}//end capacityRun()

	/**
	 * The officials of the configured source, none when no directory is wired.
	 *
	 * @param mixed $source The officials source from the file settings, null for the default.
	 *
	 * @return array The officials.
	 */
	private function officialsOf(mixed $source): array {
		if ($this->officials === null) {
			return [];
		}

		return $this->officials->officials(source: $source);
	}//end officialsOf()

	/**
	 * Put the suggested capacity and its source on a PERSON relation (REQ-DKP-001).
	 *
	 * The suggestion never sets skipAnonymization: an unconfirmed suggestion is
	 * anonymised like any other occurrence until a reviewer confirms it (REQ-DKP-002).
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param array          $detected The detected entity.
	 * @param string         $context  The text around the occurrence.
	 * @param array|null     $capacity The capacity policy and officials (capacityRun()), null when no person was detected.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function suggestCapacity(EntityRelation $relation, array $detected, string $context, ?array $capacity): void {
		if ($capacity === null || ($detected['type'] ?? null) !== self::ENTITY_TYPE_PERSON) {
			return;
		}

		$suggestion = (new CapacitySuggester())->suggest(
			name: (string) ($detected['value'] ?? ''),
			context: $context,
			officials: $capacity['officials'],
			policy: $capacity['policy']
		);
		$relation->setCapacity($suggestion['capacity']);
		$relation->setCapacitySource($suggestion['capacitySource']);
	}//end suggestCapacity()

}//end class
