<?php

/**
 * Checks the right to write and scans the bytes of a write-file step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCP\IL10N;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Checks the right to write and scans the bytes of a write-file step.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileGuard {
	/**
	 * Constructor.
	 *
	 * @param ObjectUpdateRightsInterface      $rights       Whether the acting user may change the object.
	 * @param IL10N                            $l10n         Translations for the refusals.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes; without it nothing is written.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly IL10N $l10n,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
	) {
	}//end __construct()

	/**
	 * Refuse when the acting user may not change the object; a failing rights check counts as no right.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the acting user may not change the object.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function assertMayWrite(string $uuid, IUser $actor): void {
		try {
			$mayWrite = $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException($this->l10n->t('This flow run may not change object %s, so it cannot write a file on it.', [$uuid]));
		}
	}//end assertMayWrite()
	/**
	 * Scan the bytes as every upload is scanned; a refusal or a missing scanner fails the step.
	 *
	 * @param array{uuid: string, name: string, content: string} $write The planned write.
	 *
	 * @return array<string, mixed> The verdict.
	 *
	 * @throws RuntimeException When the bytes are refused or cannot be scanned.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	public function scanned(array $write): array {
		try {
			if ($this->malwareCheck === null) {
				throw new UploadScanUnavailable();
			}

			return $this->malwareCheck->scanBytes(fileName: $write['name'], bytes: $write['content']);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" was not written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end scanned()
	/**
	 * Store the scan verdict on the written file.
	 *
	 * @param int                  $fileId  The written file's id.
	 * @param array<string, mixed> $verdict The scan verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function recordVerdict(int $fileId, array $verdict): void {
		$this->malwareCheck?->record(fileId: $fileId, verdict: $verdict);
	}//end recordVerdict()
}//end class
