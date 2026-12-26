<?php

/**
 * The acting identity an extend-references step reads as.
 *
 * Split out of ExtendInputNode, whose class complexity and coupling sat over
 * the configured thresholds. Behaviour and messages are unchanged.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * Resolves the run's enabled acting identity for an extend-references step.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
class ExtendRunOwner {

	/**
	 * Constructor.
	 *
	 * @param IUserManager         $userManager  Resolves the acting identity.
	 * @param FlowNodePresentation $presentation Translations.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The fields to extend and the identity to read as.
	 *
	 * @param array<int, string> $properties The field paths to extend.
	 * @param array              $context    Run-level metadata.
	 *
	 * @return ExtendReferenceScope
	 *
	 * @throws RuntimeException When the run has no usable acting identity.
	 */
	public function scope(array $properties, array $context): ExtendReferenceScope {
		return new ExtendReferenceScope(properties: $properties, owner: $this->resolve(context: $context));
	}//end scope()

	/**
	 * The run's acting identity, whose rights bound the reads.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The acting identity.
	 *
	 * @throws RuntimeException When the run names no usable, enabled account.
	 */
	public function resolve(array $context): IUser {
		return $this->enabledUser(uid: $this->runAsUid(context: $context));
	}//end resolve()

	/**
	 * The run's acting identity's uid, trimmed.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run names no acting identity.
	 */
	private function runAsUid(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t('This flow run has no acting identity (runAs); reading referenced objects must be attributable.')
			);
		}

		return trim($uid);
	}//end runAsUid()

	/**
	 * The enabled account with this uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The account.
	 *
	 * @throws RuntimeException When there is no such account or it is disabled.
	 */
	private function enabledUser(string $uid): IUser {
		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not an enabled user account; reading referenced objects is refused.',
					[$uid]
				)
			);
		}

		return $user;
	}//end enabledUser()
}//end class
