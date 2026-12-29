<?php

/**
 * OpenRegister ObjectTextSimilarity
 *
 * Scores the `text` match rule of x-openregister-dedup: how alike two objects
 * are by the text signatures of the files attached to them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Service\Quality\TextSignature;

/**
 * The highest signature similarity between the attached files of two objects.
 */
final class ObjectTextSimilarity {

	/**
	 * The match rule method this scores.
	 */
	public const METHOD = 'text';

	/**
	 * The field name a scored text rule reports in `matchedOn`.
	 */
	public const MATCHED_ON = 'text';

	/**
	 * Constructor.
	 *
	 * @param FileScopeInterface         $files      Which files are attached to an object.
	 * @param TextSignatureRowsInterface $signatures The stored signatures (Core port).
	 * @param TextSignature              $signer     Estimates the similarity of two signatures.
	 */
	public function __construct(
		private readonly FileScopeInterface $files,
		private readonly TextSignatureRowsInterface $signatures,
		private readonly TextSignature $signer=new TextSignature(),
	) {
	}//end __construct()

	/**
	 * Whether a match rule is a text rule.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
	 */
	public static function isTextRule(mixed $rule): bool {
		return is_array($rule) === true && ($rule['method'] ?? null) === self::METHOD;
	}//end isTextRule()

	/**
	 * The text rules among the match rules.
	 *
	 * @param array<int, array<string, mixed>> $rules Match rules.
	 *
	 * @return list<array<string, mixed>> The text rules.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
	 */
	public function textRules(array $rules): array {
		return array_values(array_filter($rules, static fn (array $rule): bool => self::isTextRule(rule: $rule)));
	}//end textRules()

	/**
	 * The text rules of a pair scored at one similarity, each with its weight; a rule weighted 0 or less is left out.
	 *
	 * @param array<int, array<string, mixed>> $rules      Match rules.
	 * @param float                            $similarity The highest similarity between the pair's files.
	 *
	 * @return list<array{field: string, method: string, weight: float, similarity: float}>
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
	 */
	public function scoredRules(array $rules, float $similarity): array {
		$scored = [];
		foreach ($this->textRules(rules: $rules) as $rule) {
			$weight = self::weightOf(rule: $rule);
			if ($weight > 0.0) {
				$scored[] = [
					'field' => self::MATCHED_ON, 'method' => self::METHOD,
					'weight' => $weight, 'similarity' => $similarity,
				];
			}
		}

		return $scored;
	}//end scoredRules()

	/**
	 * A rule's declared weight, 1 when it declares none.
	 *
	 * @param array<string, mixed> $rule The match rule.
	 *
	 * @return float The weight.
	 */
	private static function weightOf(array $rule): float {
		if (is_numeric($rule['weight'] ?? null) === true) {
			return (float) $rule['weight'];
		}

		return 1.0;
	}//end weightOf()

	/**
	 * The signatures of the attached files of each object, in two queries plus one per thousand files.
	 *
	 * An object without attached files, or whose files carry no signature, maps to an empty list.
	 *
	 * @param list<string> $uuids The objects.
	 *
	 * @return array<string, list<list<int>>> Uuid => the signatures of its files.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
	 */
	public function signaturesOf(array $uuids): array {
		$uuids = array_values(array_unique(array_filter($uuids, static fn (string $uuid): bool => $uuid !== '')));
		if ($uuids === []) {
			return [];
		}

		$fileIdsByObject = $this->files->fileIdsOfObjects(uuids: $uuids);
		$allFileIds      = self::allFileIds(fileIdsByObject: $fileIdsByObject);

		$rows       = $this->signatureRows(fileIds: $allFileIds);
		$signatures = [];
		foreach ($uuids as $uuid) {
			$signatures[$uuid] = self::signatureValues(fileIds: ($fileIdsByObject[$uuid] ?? []), rows: $rows);
		}

		return $signatures;
	}//end signaturesOf()

	/**
	 * The stored signatures of these files, without a query when there are none.
	 *
	 * @param list<int> $fileIds The file ids.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\TextSignature> The rows, by file id.
	 */
	private function signatureRows(array $fileIds): array {
		if ($fileIds === []) {
			return [];
		}

		return $this->signatures->findByFileIds(fileIds: $fileIds);
	}//end signatureRows()

	/**
	 * Every file id of every object, as integers, in order.
	 *
	 * @param array<string, array<int, int|string>> $fileIdsByObject The file ids per object uuid.
	 *
	 * @return list<int>
	 */
	private static function allFileIds(array $fileIdsByObject): array {
		$allFileIds = [];
		foreach ($fileIdsByObject as $fileIds) {
			array_push($allFileIds, ...array_map('intval', $fileIds));
		}

		return $allFileIds;
	}//end allFileIds()

	/**
	 * The signature values of one object's files, in order, leaving out a file without a signature row.
	 *
	 * @param array<int, int|string>                          $fileIds The object's file ids.
	 * @param array<int, \OCA\OpenRegister\Db\TextSignature> $rows    The signature rows, by file id.
	 *
	 * @return list<array<mixed>>
	 */
	private static function signatureValues(array $fileIds, array $rows): array {
		$values = [];
		foreach ($fileIds as $fileId) {
			$signature = ($rows[(int) $fileId] ?? null)?->getSignatureValues();
			if ($signature !== null) {
				$values[] = $signature;
			}
		}

		return $values;
	}//end signatureValues()

	/**
	 * The highest estimated similarity between any file of one object and any file of the other.
	 *
	 * @param list<list<int>> $first  The signatures of the first object's files.
	 * @param list<list<int>> $second The signatures of the second object's files.
	 *
	 * @return float 0 to 1; 0 when either object has no signed file.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
	 */
	public function similarity(array $first, array $second): float {
		$best = 0.0;
		foreach ($first as $left) {
			foreach ($second as $right) {
				$best = max($best, $this->signer->estimate(first: $left, second: $right));
			}
		}

		return $best;
	}//end similarity()
}//end class
