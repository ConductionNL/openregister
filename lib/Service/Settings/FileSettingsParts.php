<?php

/**
 * File Settings Parts
 *
 * Builds the parts of the file settings that have their own rules: the text
 * extraction ceiling, the upload settings, the review default and the original
 * retention, and tells a refused value from a failed save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ProcessSettingKeysInterface;
use LogicException;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The parts of the file settings with their own rules, for FileSettingsHandler.
 *
 * Each method is the handler's former private step, moved unchanged, so the
 * handler depends on this one class instead of on each part's rules.
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
 */
final class FileSettingsParts
{

	/**
	 * The text extraction ceiling in bytes when none is set (ExtractionCeiling::DEFAULT_BYTES).
	 *
	 * @var int
	 */
	public const DEFAULT_CEILING_BYTES = ExtractionCeiling::DEFAULT_BYTES;

	/**
	 * Files' rules for the archive bounds, mask forms and pattern sets, which the handler cannot work without.
	 *
	 * @param FileSettingRulesInterface|null $rules The rules the handler was built with.
	 *
	 * @return FileSettingRulesInterface
	 *
	 * @throws LogicException When the handler was built without them.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function requiredRules(?FileSettingRulesInterface $rules): FileSettingRulesInterface {
		if ($rules === null) {
			throw new LogicException('FileSettingsHandler needs the file setting rules (FileSettingRulesInterface).');
		}

		return $rules;
	}//end requiredRules()

	/**
	 * The file settings with the text extraction ceiling in bytes and the legacy ceiling keys removed.
	 *
	 * @param array<string, mixed> $fileSettings The file settings to rewrite.
	 * @param array<string, mixed> $source       The settings the ceiling is read from.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function withCeiling(array $fileSettings, array $source): array {
		$textExtraction = ($fileSettings[FileSettingsHandler::TEXT_EXTRACTION_KEY] ?? []);
		if (is_array($textExtraction) === false) {
			$textExtraction = [];
		}

		$textExtraction['maxBytes'] = ExtractionCeiling::fromSettings(fileSettings: $source)->maxBytes;
		$fileSettings[FileSettingsHandler::TEXT_EXTRACTION_KEY] = $textExtraction;
		foreach (FileSettingsHandler::LEGACY_CEILING_KEYS as $legacyKey) {
			unset($fileSettings[$legacyKey]);
		}

		return $fileSettings;
	}//end withCeiling()

	/**
	 * The upload settings as read: the stored part size and session lifetime, else their defaults.
	 *
	 * @param mixed $stored The stored upload settings, or null when none are stored.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function readableUpload(mixed $stored): array {
		return (new UploadSettingsValues())->readableUpload(stored: $stored);
	}//end readableUpload()

	/**
	 * The upload settings to store from a save.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 * @param array<string, mixed> $stored   The stored file settings.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function uploadToStore(array $fileData, array $stored): array {
		return (new UploadSettingsValues())->uploadToStore(fileData: $fileData, stored: $stored);
	}//end uploadToStore()

	/**
	 * The file settings with the instance review default a save leaves.
	 *
	 * A save without the key keeps the stored declaration; an explicit null clears it.
	 * Refuses a declaration that names an ownership nobody can honour (FileReviewDefault::submitted()).
	 *
	 * @param array<string, mixed>    $fileConfig The file settings to store.
	 * @param array<string, mixed>    $fileData   The settings being saved.
	 * @param array<string, mixed>    $stored     The stored file settings.
	 * @param ContainerInterface|null $container  Resolves the review policy port.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function withReviewDefault(array $fileConfig, array $fileData, array $stored, ?ContainerInterface $container): array {
		$key = ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY;
		if (array_key_exists($key, $fileData) === false) {
			$fileConfig[$key] = $this->storedReviewDefault(stored: $stored);
			return $fileConfig;
		}

		$fileConfig[$key] = (new FileReviewDefault(container: $container))->submitted(declaration: $fileData[$key]);

		return $fileConfig;
	}//end withReviewDefault()

	/**
	 * Whether a failed save was a refused value, which is passed on unchanged.
	 *
	 * @param Throwable $exception What the save threw.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function isUpdateRefusal(Throwable $exception): bool {
		return (new FileSettingsUpdateRefusal())->isRefusal(exception: $exception);
	}//end isUpdateRefusal()

	/**
	 * The original retention as `keep` or an ISO 8601 duration, see AnonymisationSettingsNormaliser::normaliseRetention().
	 *
	 * @param mixed $value The stored or submitted retention.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function normaliseRetention(mixed $value): string {
		return AnonymisationSettingsNormaliser::normaliseRetention(value: $value);
	}//end normaliseRetention()

	/**
	 * The review default already stored, kept when a save does not name one.
	 *
	 * @param array<string, mixed> $stored The stored file settings.
	 *
	 * @return array<string, mixed>|null The stored policy, or null when none is stored.
	 */
	private function storedReviewDefault(array $stored): ?array {
		$declaration = ($stored[ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY] ?? null);
		if (is_array($declaration) === true) {
			return $declaration;
		}

		return null;
	}//end storedReviewDefault()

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
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function boundedBatchSize(mixed $batchSize): int {
		return max(1, min((int) $batchSize, 500));
	}//end boundedBatchSize()
}//end class
