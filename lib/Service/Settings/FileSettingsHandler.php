<?php

/**
 * OpenRegister File Settings Handler
 *
 * This file contains the handler class for managing file management configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service\Settings;

use DateInterval;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AnonymisationMethodsInterface;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use OCA\OpenRegister\Files\Service\File\MaskForm;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface;
use OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator;
use OCA\OpenRegister\Service\Decision\ReviewPolicy;
use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCP\IAppConfig;
use RuntimeException;
use Throwable;

/**
 * Handler for file management settings operations.
 *
 * This handler is responsible for managing file processing, vectorization,
 * and text extraction configuration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */
class FileSettingsHandler implements
	FileSettingsReaderInterface,
	RedactionSettingsInterface,
	UploadSettingsReaderInterface,
	CapacityPolicyReaderInterface
{

	/**
	 * App config key holding the OpenAnonymiser password.
	 *
	 * Stored on its own key, marked sensitive, and never inside the
	 * `fileManagement` blob: that blob is what the settings screen reads
	 * back, so a password in it would be returned in plain text.
	 *
	 * @var string
	 */
	public const OPENANONYMISER_CREDENTIAL_FIELD = 'openAnonymiserPassword';

	/**
	 * Former name of OPENANONYMISER_CREDENTIAL_FIELD, kept for existing callers.
	 *
	 * @deprecated Use OPENANONYMISER_CREDENTIAL_FIELD.
	 *
	 * @var string
	 */
	public const OPENANONYMISER_PASSWORD_KEY = self::OPENANONYMISER_CREDENTIAL_FIELD;

	/**
	 * The file settings key holding the anonymisation settings.
	 *
	 * @var string
	 */
	public const ANONYMISATION_KEY = 'anonymisation';

	/**
	 * The anonymisation settings key holding the mask form per entity type.
	 *
	 * @var string
	 */
	public const MASK_FORMS_KEY = 'maskForms';

	/**
	 * The file settings key holding the text extraction settings, among them the ceiling `maxBytes`.
	 *
	 * @var string
	 */
	public const TEXT_EXTRACTION_KEY = 'textExtraction';

	/**
	 * The two former ceiling keys, never read by anything and replaced by `textExtraction.maxBytes`.
	 *
	 * @var string[]
	 */
	public const LEGACY_CEILING_KEYS = ['maxFileSizeMB', 'maxFileSize'];

	/**
	 * The file settings key holding the upload-in-parts settings.
	 *
	 * @var string
	 */
	public const UPLOAD_KEY = 'upload';

	/**
	 * The anonymisation setting that makes output wait for a person's check.
	 */
	public const REQUIRE_REVIEW_KEY = 'requireReview';

	/**
	 * The file settings returned when none are stored, and the default of every key on update.
	 *
	 * The enabled file types are LLPhant-friendly: native PHP support plus common
	 * library-based formats. extractionScope is none, all, folders or objects;
	 * textExtractor llphant or dolphin; extractionMode background, immediate or
	 * manual. openAnonymiserSource is internal (the AppAPI ExApp) or external (an
	 * operator URL); an empty openAnonymiserUsername sends no credentials.
	 * entityRecognitionMethod is regex, presidio, openanonymiser, llm or hybrid,
	 * or auto: an internal "not yet configured" marker resolved at state-query
	 * time to the recommended backend, never shown as a UI option.
	 * openAnonymiserPasswordSet is filled in on every read.
	 *
	 * @var array<string, mixed>
	 */
	private const FILE_DEFAULTS = [
		'vectorizationEnabled' => false,
		'provider' => null,
		'chunkingStrategy' => 'RECURSIVE_CHARACTER',
		'chunkSize' => 1000,
		'chunkOverlap' => 200,
		'enabledFileTypes' => ['txt', 'md', 'html', 'json', 'xml', 'csv', 'pdf', 'docx', 'doc', 'xlsx', 'xls'],
		'ocrEnabled' => false,
		self::TEXT_EXTRACTION_KEY => ['maxBytes' => ExtractionCeiling::DEFAULT_BYTES],
		'extractionScope' => 'objects',
		'textExtractor' => 'llphant',
		'extractionMode' => 'background',
		'batchSize' => 10,
		'dolphinApiEndpoint' => '',
		'dolphinApiKey' => '',
		'presidioApiEndpoint' => '',
		'openAnonymiserApiEndpoint' => '',
		'openAnonymiserSource' => 'internal',
		'openAnonymiserUsername' => '',
		'openAnonymiserPasswordSet' => false,
		'entityRecognitionEnabled' => false,
		'entityRecognitionMethod' => 'auto',
		self::ANONYMISATION_KEY => [
			'confidenceThreshold' => self::DEFAULT_CONFIDENCE_THRESHOLD,
			'capacityPolicy' => CapacityPolicy::DEFAULT,
			'officialsSource' => null,
			'personRegister' => null,
			'personRegisterBoost' => PersonRegisterSource::DEFAULT_BOOST,
			'placeRegister' => null,
		],
		ArchiveBounds::SETTINGS_KEY => ArchiveBounds::DEFAULTS,
		self::UPLOAD_KEY => ['partSizeBytes' => self::DEFAULT_PART_SIZE, 'sessionTtl' => self::DEFAULT_SESSION_TTL],
	];

	/**
	 * Constructor for FileSettingsHandler
	 *
	 * The app id comes from AppIdentity::APP_ID (ADR-011 Rule 4).
	 *
	 * @param IAppConfig $appConfig Configuration service.
	 * @param OwnSettingsChangeRecorder|null $changeRecorder Records every save on the audit trail (openregister#4100).
	 * @param EntityPatternSetSetting|null $patternSets The enabled jurisdiction pattern sets; without one the default is none.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?OwnSettingsChangeRecorder $changeRecorder = null,
		private readonly ?EntityPatternSetSetting $patternSets = null,
	) {
	}//end __construct()

	/**
	 * Get File Management settings only.
	 *
	 * @return array File management configuration.
	 *
	 * @throws \RuntimeException If File Management settings retrieval fails.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-1
	 */
	public function getFileSettingsOnly(): array {
		try {
			$fileConfig = $this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', '');
			if (empty($fileConfig) === true) {
				$defaults = self::FILE_DEFAULTS;
				$defaults['openAnonymiserPasswordSet'] = $this->hasOpenAnonymiserPassword();
				$defaults[EntityPatternSetSetting::SETTINGS_KEY] = $this->patternSetSetting()->defaultCodes();
				return $defaults;
			}

			return $this->readableFileSettings(fileSettings: json_decode($fileConfig, true));
		} catch (Exception $e) {
			throw new RuntimeException('Failed to retrieve File Management settings: ' . $e->getMessage());
		}//end try
	}//end getFileSettingsOnly()

	/**
	 * Stored file settings as a read returns them.
	 *
	 * The same batch size bound as updateFileSettings() applies on the way out.
	 * Values stored before that clamp existed are still in appconfig (the
	 * previous write path accepted 0, negatives and anything above 500) and the
	 * cron job hands batchSize straight to extractPendingFiles(), so a bound that
	 * only guards the write path leaves those installations unprotected. The
	 * password is never part of a settings read, only whether one is set.
	 *
	 * @param mixed $fileSettings The decoded stored settings; anything but an array is returned as it is.
	 *
	 * @return mixed
	 */
	private function readableFileSettings($fileSettings) {
		if (is_array($fileSettings) === false) {
			return $fileSettings;
		}

		if (array_key_exists('batchSize', $fileSettings) === true) {
			$fileSettings['batchSize'] = $this->boundedBatchSize(batchSize: $fileSettings['batchSize']);
		}

		// The archive bounds always read whole: an install saved before they
		// existed still states the bounds archives are opened under.
		$fileSettings[ArchiveBounds::SETTINGS_KEY] = ArchiveBounds::fromSettings(fileSettings: $fileSettings)->toArray();

		// The extraction ceiling always reads as bytes, and an install the repair
		// step has not reached yet states the ceiling its legacy key held.
		$fileSettings = self::withCeiling(fileSettings: $fileSettings, source: $fileSettings);
		$fileSettings[self::UPLOAD_KEY] = self::readableUpload(stored: ($fileSettings[self::UPLOAD_KEY] ?? null));

		unset($fileSettings[self::OPENANONYMISER_CREDENTIAL_FIELD]);
		$fileSettings[self::ANONYMISATION_KEY] = $this->readableAnonymisation(stored: ($fileSettings[self::ANONYMISATION_KEY] ?? null));
		$fileSettings['openAnonymiserUsername'] = (string) ($fileSettings['openAnonymiserUsername'] ?? '');
		$fileSettings['openAnonymiserPasswordSet'] = $this->hasOpenAnonymiserPassword();

		// Never saved, the enabled pattern sets follow the phone region.
		$fileSettings[EntityPatternSetSetting::SETTINGS_KEY] = $this->patternSetSetting()->read(stored: $fileSettings);

		return $fileSettings;
	}//end readableFileSettings()

	/**
	 * The settings with `textExtraction.maxBytes` stated and the legacy ceiling keys gone.
	 *
	 * The ceiling comes from the source: its `textExtraction.maxBytes`, else its
	 * `maxFileSizeMB` read as mebibytes, else the default (ExtractionCeiling).
	 * Other keys under `textExtraction` are kept.
	 *
	 * @param array<string, mixed> $fileSettings The settings to state the ceiling on.
	 * @param array<string, mixed> $source       The settings the ceiling is read from.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-1-1
	 */
	public static function withCeiling(array $fileSettings, array $source): array {
		$textExtraction = ($fileSettings[self::TEXT_EXTRACTION_KEY] ?? []);
		if (is_array($textExtraction) === false) {
			$textExtraction = [];
		}

		$textExtraction['maxBytes'] = ExtractionCeiling::fromSettings(fileSettings: $source)->maxBytes;
		$fileSettings[self::TEXT_EXTRACTION_KEY] = $textExtraction;
		foreach (self::LEGACY_CEILING_KEYS as $legacyKey) {
			unset($fileSettings[$legacyKey]);
		}

		return $fileSettings;
	}//end withCeiling()

	/**
	 * The upload-in-parts settings, from the stored file settings: the part size
	 * and the session lifetime, each its default when nothing usable is stored.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-3
	 */
	public function uploadSettings(): array {
		$settings = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		if (is_array($settings) === false) {
			return self::readableUpload(stored: null);
		}

		return self::readableUpload(stored: ($settings[self::UPLOAD_KEY] ?? null));
	}//end uploadSettings()

	/**
	 * The upload settings as a read returns them: a stored part size within the
	 * bounds and a stored duration that parses, else the defaults.
	 *
	 * @param mixed $stored The stored upload settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 */
	private static function readableUpload(mixed $stored): array {
		$settings = ['partSizeBytes' => self::DEFAULT_PART_SIZE, 'sessionTtl' => self::DEFAULT_SESSION_TTL];
		if (is_array($stored) === false) {
			return $settings;
		}

		$partSize = self::partSizeOrNull(value: ($stored['partSizeBytes'] ?? null));
		if ($partSize !== null) {
			$settings['partSizeBytes'] = $partSize;
		}

		if (self::isDuration(value: ($stored['sessionTtl'] ?? null)) === true) {
			$settings['sessionTtl'] = (string) $stored['sessionTtl'];
		}

		return $settings;
	}//end readableUpload()

	/**
	 * The upload settings to store; a part size outside 1 MiB to 100 MiB is refused.
	 *
	 * @param mixed $submitted The submitted upload settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @throws UploadPartSizeOutOfRangeException When the part size is outside the bounds.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-3
	 */
	private static function submittedUpload(mixed $submitted): array {
		if (is_array($submitted) === true
			&& array_key_exists('partSizeBytes', $submitted) === true
			&& self::partSizeOrNull(value: $submitted['partSizeBytes']) === null
		) {
			throw new UploadPartSizeOutOfRangeException(
				message: sprintf('upload.partSizeBytes must be a whole number of bytes between %d and %d.', self::MIN_PART_SIZE, self::MAX_PART_SIZE)
			);
		}

		return self::readableUpload(stored: $submitted);
	}//end submittedUpload()

	/**
	 * A part size within the bounds, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private static function partSizeOrNull(mixed $value): ?int {
		if (is_string($value) === true && ctype_digit($value) === true) {
			$value = (int) $value;
		}

		if (is_int($value) === false || $value < self::MIN_PART_SIZE || $value > self::MAX_PART_SIZE) {
			return null;
		}

		return $value;
	}//end partSizeOrNull()

	/**
	 * Whether a value is an ISO 8601 duration DateInterval reads.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isDuration(mixed $value): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		try {
			new \DateInterval($value);
			return true;
		} catch (Exception) {
			return false;
		}
	}//end isDuration()

	/**
	 * A batch size between 1 and 500.
	 *
	 * A zero or negative batch size makes the cron job extract nothing and report
	 * "no pending files" for a queue that is not empty, and an unbounded one lets
	 * a single tick attempt MAX_PENDING_WINDOWS x batchSize files.
	 *
	 * @param mixed $batchSize The submitted or stored batch size.
	 *
	 * @return int
	 */
	private function boundedBatchSize($batchSize): int {
		return max(1, min((int) $batchSize, 500));
	}//end boundedBatchSize()

	/**
	 * Update File Management settings only.
	 *
	 * @param array $fileData File management configuration data.
	 *
	 * @return (false|int|mixed|null|string[])[] Updated file management configuration.
	 *
	 * @throws \RuntimeException If File Management settings update fails.
	 *
	 * @psalm-return array{vectorizationEnabled: false|mixed, provider: mixed|null,
	 *     chunkingStrategy: 'RECURSIVE_CHARACTER'|mixed, chunkSize: 1000|mixed,
	 *     chunkOverlap: 200|mixed,
	 *     enabledFileTypes: list{'txt', 'md', 'html', 'json', 'xml', 'csv', 'pdf',
	 *     'docx', 'doc', 'xlsx', 'xls'}|mixed, ocrEnabled: false|mixed,
	 *     textExtraction: array{maxBytes: int}, extractionScope: 'objects'|mixed,
	 *     textExtractor: 'llphant'|mixed, extractionMode: 'background'|mixed,
	 *     batchSize: 10|mixed,
	 *     dolphinApiEndpoint: ''|mixed, dolphinApiKey: ''|mixed}
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-1
	 */
	public function updateFileSettingsOnly(array $fileData): array {
		try {
			$fileConfig = $this->submittedFileSettings(fileData: $fileData);
			$this->storeRecorded(fileConfig: $fileConfig, fileData: $fileData);

			$fileConfig['openAnonymiserPasswordSet'] = $this->hasOpenAnonymiserPassword();

			return $fileConfig;
		} catch (ConfidenceThresholdOutOfRangeException $e) {
			// The caller's value to correct, kept recognisable so the controller answers 400.
			throw $e;
		} catch (UnknownPatternSetException $e) {
			// A refused value, answered as 400 naming the code: not a failure to store.
			throw $e;
		} catch (UnknownMaskFormException $e) {
			// A refused mask form, answered as 400 naming the entity type.
			throw $e;
		} catch (UploadPartSizeOutOfRangeException $e) {
			// A refused part size, answered as 400 naming the bounds.
			throw $e;
		} catch (PersonRegisterPurposeMissingException $e) {
			// A persons register without a purpose, answered as 400 (REQ-DKP-003).
			throw $e;
		} catch (Exception $e) {
			throw new RuntimeException('Failed to update File Management settings: ' . $e->getMessage());
		}//end try
	}//end updateFileSettingsOnly()

	/**
	 * Store the file settings and the anonymiser password, recording the change.
	 *
	 * The snapshot is taken before either write and the change is recorded after
	 * both, so one audit entry covers the whole save.
	 *
	 * @param array<string, mixed> $fileConfig The file settings to store.
	 * @param array<string, mixed> $fileData   The settings being written, for the password.
	 *
	 * @return void
	 */
	private function storeRecorded(array $fileConfig, array $fileData): void {
		$auditKeys = ['fileManagement', OwnSettingsChangeRecorder::PLAIN_PREFIX . self::OPENANONYMISER_CREDENTIAL_FIELD];
		$before = $this->changeRecorder?->snapshot(keys: $auditKeys);
		$this->appConfig->setValueString(AppIdentity::APP_ID, 'fileManagement', json_encode($fileConfig));
		$this->storeOpenAnonymiserPassword(fileData: $fileData);
		if ($before !== null) {
			$this->changeRecorder?->record(before: $before, keys: $auditKeys);
		}
	}//end storeRecorded()

	/**
	 * The file settings to store: every default key from the submitted value, the
	 * stored value when the save does not name it, or its default; the batch size
	 * bounded, the user name trimmed, and the review default (who owns a redaction
	 * decision on a file that belongs to no schema).
	 *
	 * @param array<string, mixed> $fileData The submitted settings.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	private function submittedFileSettings(array $fileData): array {
		$stored     = $this->storedFileSettings();
		$fileConfig = [];
		foreach (self::FILE_DEFAULTS as $key => $default) {
			// A key the save does not name keeps its stored value (PATCH semantics);
			// a key it names, null included, is taken as sent with null meaning the default.
			if (array_key_exists($key, $fileData) === false && array_key_exists($key, $stored) === true) {
				$fileConfig[$key] = $stored[$key];
				continue;
			}

			$fileConfig[$key] = $fileData[$key] ?? $default;
		}

		unset($fileConfig['openAnonymiserPasswordSet']);
		$fileConfig['batchSize'] = $this->boundedBatchSize(batchSize: $fileConfig['batchSize']);
		$fileConfig[ArchiveBounds::SETTINGS_KEY] = ArchiveBounds::fromSettings(fileSettings: $fileConfig)->toArray();
		$fileConfig = self::withCeiling(fileSettings: $fileConfig, source: $fileData);
		$fileConfig[self::UPLOAD_KEY] = self::submittedUpload(submitted: ($fileData[self::UPLOAD_KEY] ?? null));
		$fileConfig['openAnonymiserUsername'] = trim((string) $fileConfig['openAnonymiserUsername']);
		$fileConfig[ReviewPolicy::SETTINGS_KEY] = $this->reviewDefault(fileData: $fileData);
		$fileConfig[self::ANONYMISATION_KEY] = $this->submittedAnonymisation(fileData: $fileData);

		$patternSets = $this->submittedPatternSets(fileData: $fileData);
		if ($patternSets !== null) {
			$fileConfig[EntityPatternSetSetting::SETTINGS_KEY] = $patternSets;
		}

		return $fileConfig;
	}//end submittedFileSettings()

	/**
	 * The minimum confidence a detection needs, from the organisation's file settings.
	 *
	 * Read at request time by every detection path, so a changed setting applies
	 * to the next detection without a restart.
	 *
	 * @return float A number between 0 and 1; the default when none is stored.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	public function confidenceThreshold(): float {
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', '');
		$settings = json_decode($stored, true);
		if (is_array($settings) === false) {
			return self::DEFAULT_CONFIDENCE_THRESHOLD;
		}

		return $this->readableAnonymisation(stored: ($settings[self::ANONYMISATION_KEY] ?? null))['confidenceThreshold'];
	}//end confidenceThreshold()

	/**
	 * The anonymisation settings as a read returns them: a stored threshold
	 * between 0 and 1, else the default.
	 *
	 * @param mixed $stored The stored anonymisation settings.
	 *
	 * @return array<string, mixed> The settings, with confidenceThreshold a float.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	private function readableAnonymisation(mixed $stored): array {
		$settings = [];
		if (is_array($stored) === true) {
			$settings = $stored;
		}

		$threshold = ($settings['confidenceThreshold'] ?? null);
		$settings['confidenceThreshold'] = self::DEFAULT_CONFIDENCE_THRESHOLD;
		if (self::isThreshold(value: $threshold) === true) {
			$settings['confidenceThreshold'] = (float) $threshold;
		}

		$settings['capacityPolicy'] = CapacityPolicy::fromStored(stored: ($settings['capacityPolicy'] ?? null))->rules();
		$settings['officialsSource'] = OfficialsSource::normalise(value: ($settings['officialsSource'] ?? null));
		$settings['personRegister'] = PersonRegisterSource::personRegister(value: ($settings['personRegister'] ?? null));
		$settings['personRegisterBoost'] = PersonRegisterSource::boost(value: ($settings['personRegisterBoost'] ?? null));
		$settings['placeRegister'] = PersonRegisterSource::placeRegister(value: ($settings['placeRegister'] ?? null));
		if (array_key_exists(self::REQUIRE_REVIEW_KEY, $settings) === true) {
			$settings[self::REQUIRE_REVIEW_KEY] = ($settings[self::REQUIRE_REVIEW_KEY] === true);
		}

		if (array_key_exists(self::FOUR_EYES_KEY, $settings) === true) {
			$settings[self::FOUR_EYES_KEY] = ($settings[self::FOUR_EYES_KEY] === true);
		}

		if (array_key_exists(self::ORIGINAL_RETENTION_KEY, $settings) === true) {
			$settings[self::ORIGINAL_RETENTION_KEY] = self::normaliseRetention(value: $settings[self::ORIGINAL_RETENTION_KEY]);
		}

		if (array_key_exists(BackendStatement::SETTINGS_KEY, $settings) === true) {
			$settings[BackendStatement::SETTINGS_KEY] = self::statedBackends(statements: $settings[BackendStatement::SETTINGS_KEY]);
		}

		return $settings;
	}//end readableAnonymisation()

	/**
	 * Whether anonymised output waits for a person's check of every detection.
	 *
	 * Off unless an administrator switched it on: only `true` turns it on.
	 *
	 * @return bool True when review is required.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	public function requireReview(): bool {
		return (($this->storedAnonymisation()[self::REQUIRE_REVIEW_KEY] ?? false) === true);
	}//end requireReview()

	/**
	 * Whether the person who checked a document may not also anonymise it.
	 * Off unless an administrator switched it on: only `true` turns it on.
	 *
	 * @return bool True when a colleague must anonymise what someone checked.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	public function fourEyes(): bool {
		return (($this->storedAnonymisation()[self::FOUR_EYES_KEY] ?? false) === true);
	}//end fourEyes()

	/**
	 * How long an unredacted original is kept after its redacted copy is
	 * published: `keep` (the default, nothing is deleted) or an ISO 8601
	 * duration such as `P90D`.
	 *
	 * @return string The retention.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function originalRetention(): string {
		return self::normaliseRetention(value: ($this->storedAnonymisation()[self::ORIGINAL_RETENTION_KEY] ?? null));
	}//end originalRetention()

	/**
	 * A retention as stored: an ISO 8601 duration that reads, else `keep`,
	 * so a value that cannot be read never deletes anything.
	 *
	 * @param mixed $value The submitted or stored value.
	 *
	 * @return string `keep` or the duration.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public static function normaliseRetention(mixed $value): string {
		if (is_string($value) === false || preg_match('/^P(?!$)(\d+Y)?(\d+M)?(\d+W)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?$/', $value) !== 1) {
			return self::ORIGINAL_RETENTION_KEEP;
		}

		try {
			new DateInterval($value);
		} catch (Throwable $unreadable) {
			return self::ORIGINAL_RETENTION_KEEP;
		}

		return $value;
	}//end normaliseRetention()

	/**
	 * The administrators' statements, per backend an administrator can state.
	 *
	 * The pattern backend is always the product's and is never stored. An
	 * OpenAnonymiser statement is kept for when the source is external.
	 *
	 * @param mixed $statements The stored or submitted statements.
	 *
	 * @return array<string, array{trainingUse: string, retention: string}>
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
	 */
	private static function statedBackends(mixed $statements): array {
		if (is_array($statements) === false) {
			return [];
		}

		$stated = [];
		foreach (AnonymisationMethodsInterface::METHODS as $backend) {
			if ($backend === AnonymisationMethodsInterface::METHOD_REGEX || array_key_exists($backend, $statements) === false) {
				continue;
			}

			$stated[$backend] = BackendStatement::stated(stored: $statements[$backend])->toStored();
		}

		return $stated;
	}//end statedBackends()

	/**
	 * The organisation's capacity policy (REQ-DKP-001): the stored one, else the shipped default.
	 *
	 * @return CapacityPolicy
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function capacityPolicy(): CapacityPolicy {
		return CapacityPolicy::fromStored(stored: $this->storedAnonymisation()['capacityPolicy'] ?? null);
	}//end capacityPolicy()

	/**
	 * Where the register of officials is read from, or null when none is configured (REQ-DKP-001).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function officialsSource(): ?array {
		return OfficialsSource::normalise(value: $this->storedAnonymisation()['officialsSource'] ?? null);
	}//end officialsSource()

	/**
	 * The persons register a person detection is matched against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null The source and its purpose.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegister(): ?array {
		return PersonRegisterSource::personRegister(value: $this->storedAnonymisation()['personRegister'] ?? null);
	}//end personRegister()

	/**
	 * The confidence a persons register match adds (REQ-DKP-003), default 0.2.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegisterBoost(): float {
		return PersonRegisterSource::boost(value: $this->storedAnonymisation()['personRegisterBoost'] ?? null);
	}//end personRegisterBoost()

	/**
	 * The street or place register a person detection is checked against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function placeRegister(): ?array {
		return PersonRegisterSource::placeRegister(value: $this->storedAnonymisation()['placeRegister'] ?? null);
	}//end placeRegister()

	/**
	 * The stored file settings, as stored.
	 *
	 * @return array<string, mixed> Empty when none are stored.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	private function storedFileSettings(): array {
		$settings = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		if (is_array($settings) === false) {
			return [];
		}

		return $settings;
	}//end storedFileSettings()

	/**
	 * The stored anonymisation settings, as stored.
	 *
	 * @return array<string, mixed> Empty when none are stored.
	 */
	private function storedAnonymisation(): array {
		$settings = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		if (is_array($settings) === false || is_array($settings[self::ANONYMISATION_KEY] ?? null) === false) {
			return [];
		}

		return $settings[self::ANONYMISATION_KEY];
	}//end storedAnonymisation()

	/**
	 * The anonymisation settings to store from a save: the submitted ones, or the
	 * stored ones when the save does not name them.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 *
	 * @return array<string, mixed> The settings to store.
	 *
	 * @throws ConfidenceThresholdOutOfRangeException When the threshold is not a number between 0 and 1.
	 * @throws UnknownMaskFormException                When a mask form is unknown or its n is below 1.
	 * @throws PersonRegisterPurposeMissingException   When a persons register is named without a purpose.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 * @spec openspec/changes/anonymisation-placeholder-id-scope/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	private function submittedAnonymisation(array $fileData): array {
		$submitted = ($fileData[self::ANONYMISATION_KEY] ?? null);
		if (is_array($submitted) === false) {
			$submitted = ['confidenceThreshold' => $this->confidenceThreshold()];
		}

		if (array_key_exists(self::MASK_FORMS_KEY, $submitted) === true) {
			$submitted[self::MASK_FORMS_KEY] = MaskForm::normalise(maskForms: $submitted[self::MASK_FORMS_KEY]);
		}

		if (array_key_exists(self::MASK_FORMS_KEY, $submitted) === false) {
			$submitted = $this->withStoredMaskForms(settings: $submitted);
		}

		if (array_key_exists('confidenceThreshold', $submitted) === false) {
			$submitted['confidenceThreshold'] = $this->confidenceThreshold();
		}

		// A save that does not name the capacity policy or the officials
		// source keeps the stored ones (REQ-DKP-001); what is kept is
		// normalised, so an unknown capacity or decision never reaches a run.
		$kept       = [
			'capacityPolicy'               => true,
			'officialsSource'              => true,
			'personRegister'               => true,
			'personRegisterBoost'          => true,
			'placeRegister'                => true,
			self::REQUIRE_REVIEW_KEY       => true,
			self::FOUR_EYES_KEY            => true,
			self::ORIGINAL_RETENTION_KEY   => true,
			BackendStatement::SETTINGS_KEY => true,
		];
		$submitted += array_intersect_key($this->storedAnonymisation(), $kept);
		if (array_key_exists(self::REQUIRE_REVIEW_KEY, $submitted) === true) {
			$submitted[self::REQUIRE_REVIEW_KEY] = ($submitted[self::REQUIRE_REVIEW_KEY] === true);
		}

		if (array_key_exists(self::FOUR_EYES_KEY, $submitted) === true) {
			$submitted[self::FOUR_EYES_KEY] = ($submitted[self::FOUR_EYES_KEY] === true);
		}

		if (array_key_exists(self::ORIGINAL_RETENTION_KEY, $submitted) === true) {
			$submitted[self::ORIGINAL_RETENTION_KEY] = self::normaliseRetention(value: $submitted[self::ORIGINAL_RETENTION_KEY]);
		}
		$submitted['capacityPolicy'] = CapacityPolicy::fromStored(stored: ($submitted['capacityPolicy'] ?? null))->rules();
		$submitted['officialsSource'] = OfficialsSource::normalise(value: ($submitted['officialsSource'] ?? null));
		$submitted['personRegister'] = PersonRegisterSource::submittedPersonRegister(value: ($submitted['personRegister'] ?? null));
		$submitted['personRegisterBoost'] = PersonRegisterSource::boost(value: ($submitted['personRegisterBoost'] ?? null));
		$submitted['placeRegister'] = PersonRegisterSource::placeRegister(value: ($submitted['placeRegister'] ?? null));
		// Training use and retention per backend (REQ-ADI-003): kept when a save
		// does not name them; the product's own statements are never stored.
		$submitted[BackendStatement::SETTINGS_KEY] = self::statedBackends(statements: ($submitted[BackendStatement::SETTINGS_KEY] ?? null));
		if ($submitted[BackendStatement::SETTINGS_KEY] === []) {
			unset($submitted[BackendStatement::SETTINGS_KEY]);
		}

		if (self::isThreshold(value: $submitted['confidenceThreshold']) === false) {
			throw new ConfidenceThresholdOutOfRangeException(message: 'anonymisation.confidenceThreshold must be a number between 0 and 1');
		}

		$submitted['confidenceThreshold'] = (float) $submitted['confidenceThreshold'];

		return $submitted;
	}//end submittedAnonymisation()

	/**
	 * The mask form per entity type, from the organisation's file settings.
	 *
	 * Read at anonymisation time, so a saved form applies to the next document.
	 * A stored value that no longer validates masks nothing: the placeholder is
	 * the form that reveals least.
	 *
	 * @return array<string, array{form: string, n?: int}> Entity type to form; empty when none is set.
	 *
	 * @spec openspec/changes/anonymisation-placeholder-id-scope/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	public function maskForms(): array {
		$settings = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		$stored = ($settings[self::ANONYMISATION_KEY][self::MASK_FORMS_KEY] ?? null);
		if (is_array($stored) === false) {
			return [];
		}

		try {
			return MaskForm::normalise(maskForms: $stored);
		} catch (UnknownMaskFormException) {
			return [];
		}
	}//end maskForms()

	/**
	 * The anonymisation settings with the stored mask forms kept, when there are any.
	 *
	 * @param array<string, mixed> $settings The anonymisation settings being stored.
	 *
	 * @return array<string, mixed> The settings.
	 */
	private function withStoredMaskForms(array $settings): array {
		$maskForms = $this->maskForms();
		if ($maskForms !== []) {
			$settings[self::MASK_FORMS_KEY] = $maskForms;
		}

		return $settings;
	}//end withStoredMaskForms()

	/**
	 * Whether a value is a number between 0 and 1, bounds included.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isThreshold(mixed $value): bool {
		if (is_int($value) === false && is_float($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return false;
		}

		$number = (float) $value;

		return $number >= 0.0 && $number <= 1.0;
	}//end isThreshold()

	/**
	 * The enabled pattern sets to store: the submitted list validated, else the
	 * list already saved, else null so the setting keeps following the phone region.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 *
	 * @return array<int, string>|null
	 *
	 * @throws UnknownPatternSetException When the submitted list names an unknown code.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	private function submittedPatternSets(array $fileData): ?array {
		if (array_key_exists(EntityPatternSetSetting::SETTINGS_KEY, $fileData) === true) {
			return $this->patternSetSetting()->submitted(codes: $fileData[EntityPatternSetSetting::SETTINGS_KEY]);
		}

		$stored = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		if (is_array($stored) === true && is_array($stored[EntityPatternSetSetting::SETTINGS_KEY] ?? null) === true) {
			return $stored[EntityPatternSetSetting::SETTINGS_KEY];
		}

		return null;
	}//end submittedPatternSets()

	/**
	 * The pattern set setting, or one without a phone region when none was injected.
	 *
	 * @return EntityPatternSetSetting
	 */
	private function patternSetSetting(): EntityPatternSetSetting {
		return ($this->patternSets ?? new EntityPatternSetSetting());
	}//end patternSetSetting()

	/**
	 * The instance review default from a settings save, refused when unsound.
	 *
	 * A save without the key keeps the stored declaration; an explicit null clears it.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 *
	 * @return array<string, mixed>|null The declaration to store, or null when there is none.
	 *
	 * @throws InvalidArgumentException When the declaration names an ownership nobody can honour.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	private function reviewDefault(array $fileData): ?array {
		if (array_key_exists(ReviewPolicy::SETTINGS_KEY, $fileData) === false) {
			return $this->storedReviewDefault();
		}

		$declaration = $fileData[ReviewPolicy::SETTINGS_KEY];
		if ($declaration === null) {
			return null;
		}

		$errors = (new ReviewAnnotationValidator())->validate(configuration: [ReviewPolicy::ANNOTATION => $declaration]);
		if ($errors !== []) {
			throw new InvalidArgumentException(implode(' ', array_column($errors, 'message')));
		}

		return ReviewPolicy::fromDeclaration(declaration: $declaration)->toArray();
	}//end reviewDefault()

	/**
	 * The review default already stored, kept when a save does not name one.
	 *
	 * @return array<string, mixed>|null The stored policy, or null when none is stored.
	 */
	private function storedReviewDefault(): ?array {
		$stored = ($this->getFileSettingsOnly()[ReviewPolicy::SETTINGS_KEY] ?? null);
		if (is_array($stored) === true) {
			return $stored;
		}

		return null;
	}//end storedReviewDefault()

	/**
	 * The stored OpenAnonymiser password, for the outgoing request only.
	 *
	 * Never return this from a settings endpoint and never log it.
	 *
	 * @return string The password, or an empty string when none is set.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function getOpenAnonymiserPassword(): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, self::OPENANONYMISER_CREDENTIAL_FIELD, '');
	}//end getOpenAnonymiserPassword()

	/**
	 * Whether an OpenAnonymiser password is stored.
	 *
	 * @return bool True when a non-empty password is stored.
	 */
	private function hasOpenAnonymiserPassword(): bool {
		return $this->getOpenAnonymiserPassword() !== '';
	}//end hasOpenAnonymiserPassword()

	/**
	 * Store or clear the OpenAnonymiser password from a settings write.
	 *
	 * A write that does not carry the key leaves the stored password alone,
	 * so the settings screen can save its other fields without knowing it.
	 * An empty string clears it.
	 *
	 * @param array $fileData The settings being written.
	 *
	 * @return void
	 */
	private function storeOpenAnonymiserPassword(array $fileData): void {
		if (array_key_exists(self::OPENANONYMISER_CREDENTIAL_FIELD, $fileData) === false
			|| is_string($fileData[self::OPENANONYMISER_CREDENTIAL_FIELD]) === false
		) {
			return;
		}

		$this->writeOpenAnonymiserPassword(password: $fileData[self::OPENANONYMISER_CREDENTIAL_FIELD]);
	}//end storeOpenAnonymiserPassword()

	/**
	 * Store the OpenAnonymiser password as a sensitive value, or delete it when blank.
	 *
	 * @param string $password The submitted password; '' clears the stored one.
	 *
	 * @return void
	 */
	private function writeOpenAnonymiserPassword(string $password): void {
		if ($password === '') {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, self::OPENANONYMISER_CREDENTIAL_FIELD);
			return;
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::OPENANONYMISER_CREDENTIAL_FIELD,
			$password,
			sensitive: true
		);
	}//end writeOpenAnonymiserPassword()
}//end class
