<?php

/**
 * JourneyCommitOutcome: the outcome arrays of a journey step's commit: written, kept or refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;

/**
 * Builds the outcome arrays JourneyRepeatingCommit returns for the first commit and for each item.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
 */
final class JourneyCommitOutcome {

	/**
	 * An item that was written now.
	 */
	public const WRITTEN = 'written';

	/**
	 * An item a previous submit of this run already wrote.
	 */
	public const KEPT = 'kept';

	/**
	 * An item that was refused; nothing of it was written.
	 */
	public const REFUSED = 'refused';

	/**
	 * The outcome of the first commit from its submit's answer.
	 *
	 * @param array<string, mixed> $answer The submit's answer.
	 *
	 * @return array{reference: string|null, id: string|null, objects: list<array<string, mixed>>} The outcome.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function once(array $answer): array {
		return [
			'reference' => ($answer['reference'] ?? null),
			'id' => ($answer['id'] ?? null),
			'objects' => array_values((array)($answer['objects'] ?? [])),
		];
	}//end once()

	/**
	 * The first commit's outcome when every one of its objects was kept.
	 *
	 * @param array<string, string> $uuids The uuids by write name.
	 *
	 * @return array{reference: string|null, id: string|null, objects: list<array<string, mixed>>} The outcome.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function kept(array $uuids): array {
		$objects = [];
		foreach ($uuids as $name => $uuid) {
			$objects[] = ['as' => $name, 'id' => $uuid, 'reference' => $uuid, 'status' => self::KEPT];
		}

		return ['reference' => $objects[0]['reference'], 'id' => $objects[0]['id'], 'objects' => $objects];
	}//end kept()

	/**
	 * The outcome of an item its submit refused.
	 *
	 * @param FormSubmitRefusedException $refused The refusal.
	 *
	 * @return array<string, mixed> The refusal: status, code, message and findings.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function refused(FormSubmitRefusedException $refused): array {
		return [
			'status' => self::REFUSED,
			'code' => $refused->getStatus(),
			'message' => $refused->getMessage(),
			'findings' => $refused->getFindings(),
		];
	}//end refused()
}//end class
