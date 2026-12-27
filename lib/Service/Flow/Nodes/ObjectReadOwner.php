<?php

/**
 * Resolves the acting owner of an object-read step's run.
 *
 * Split out of ObjectReadNode to keep that node within the phpmd coupling and
 * class complexity limits; the methods moved here unchanged.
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
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * The account an object read runs as: the run's `runAs`, existing and enabled.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-resumed-run-must-re-resolve-its-acting-identity-before-it-continues
 */
final class ObjectReadOwner
{
	/**
	 * Constructor.
	 *
	 * @param IUserManager         $userManager  Resolves the run owner.
	 * @param FlowNodePresentation $presentation Translations.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The run's owner, whose RBAC bounds the read.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The run owner.
	 *
	 * @throws RuntimeException When the run carries no resolvable owner.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-resumed-run-must-re-resolve-its-acting-identity-before-it-continues
	 */
	public function resolveOwner(array $context): IUser {
		$uid  = $this->ownerUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not a user account; an object read must be attributable.',
					[$uid]
				)
			);
		}

		$this->assertEnabled(user: $user, uid: $uid);
		return $user;
	}//end resolveOwner()

	/**
	 * The run's acting identity, trimmed.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run carries no acting identity.
	 */
	private function ownerUid(array $context): string {
		// `runAs`, not `triggeredBy`. The two answer different questions and
		// this one is the ACCESS decision: `triggeredBy` records who caused the
		// run and is provenance, while `runAs` names whose rights its steps use.
		// For a scheduled run they differ — the cause is a schedule, the acting
		// identity is the user the trigger declares — and reading provenance here
		// is what made a scheduled read execute as whoever authored the flow.
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t('This flow run has no acting identity (runAs); an object read must be attributable.')
			);
		}

		return trim($uid);
	}//end ownerUid()

	/**
	 * Refuse a disabled acting account.
	 *
	 * A DISABLED account is not an identity work may proceed under, and
	 * `IUserManager::get()` still returns one. Rights are re-resolved at the
	 * moment work runs precisely so that a departure takes effect: a run
	 * parked for three weeks must not resume with the rights of somebody who
	 * has since been offboarded. Checking only for existence would let the
	 * most common revocation there is — disabling the account — pass
	 * unnoticed for as long as the run lives.
	 *
	 * @param IUser  $user The acting account.
	 * @param string $uid  Its uid, as the run named it.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the account is disabled.
	 */
	private function assertEnabled(IUser $user, string $uid): void {
		if ($user->isEnabled() === false) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is a disabled account; an object read is refused rather than performed on their behalf.',
					[$uid]
				)
			);
		}
	}//end assertEnabled()
}//end class
