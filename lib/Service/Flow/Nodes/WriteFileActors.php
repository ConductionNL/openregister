<?php

/**
 * Resolves the user a write-file step acts as.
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

use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * Resolves the user a write-file step acts as.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileActors {
	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves the acting user.
	 * @param IL10N $l10n Translations for the refusals.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The user the run acts as.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts as nobody, or as a disabled or unknown account.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function actingUser(array $context): IUser {
		$uid = self::actingUid(context: $context);
		if ($uid === '') {
			throw new RuntimeException(
				$this->l10n->t('This flow run acts as nobody, so a write-file step cannot write anything. Set who the flow runs as.')
			);
		}

		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException($this->l10n->t('This flow run acts as "%s", which is not an enabled user account.', [$uid]));
		}

		return $user;
	}//end actingUser()
	/**
	 * The uid the run acts as: `runAs`, else `triggeredBy`.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string The uid, or '' when the run acts as nobody.
	 */
	private static function actingUid(array $context): string {
		$uids = array_map(static fn (string $key): string => trim((string)($context[$key] ?? '')), ['runAs', 'triggeredBy']);

		return (array_values(array_filter($uids, static fn (string $uid): bool => $uid !== ''))[0] ?? '');
	}//end actingUid()
}//end class
