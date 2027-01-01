<?php

/**
 * The delegation half of saving a flow trigger: who saves it, and whether they may name its identity.
 *
 * Split out of {@see FlowTriggerValidator} to keep that class under phpmd's
 * coupling limit. The methods moved unchanged; see the validator for how a
 * save is checked as a whole.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the saving user and stamps or refuses a trigger's `runAs` delegation.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class FlowTriggerDelegation {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the user session and the delegation service.
	 * @param LoggerInterface    $logger    Records a delegation service that would not build.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uid performing this save, or null when nothing is.
	 *
	 * Null means CODE-INITIATED — a migration, a repair step, an installation
	 * seed. Those run with no session at all, and there is no principal for a
	 * grant to be checked against, so the delegation check does not apply to
	 * them. That is not a hole to be closed by falling back to the flow's owner:
	 * `flow.owner` says who may edit the definition, and treating it as the
	 * saver would let a code path assert a grant on behalf of a person who is
	 * not present and did not ask.
	 *
	 * @return string|null The saving uid, or null when code-initiated.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function savedBy(): ?string {
		try {
			$session = $this->container->get(IUserSession::class);
		} catch (Throwable $e) {
			return null;
		}

		if (($session instanceof IUserSession) === false) {
			return null;
		}

		$user = $session->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end savedBy()

	/**
	 * Refuse a trigger that names someone the saver holds no grant for.
	 *
	 * Naming YOURSELF stays free — that is not delegation, and requiring a grant
	 * for it would make the ordinary case need a record nobody would ever answer.
	 *
	 * 🔴 A PASS HERE IS NOT STANDING AUTHORIZATION. It answers "may this be
	 * saved", judged against the grants that exist at save time. The grant can be
	 * revoked before the schedule ever fires, which is why the fire path resolves
	 * again rather than trusting that the definition was once valid. Save-time
	 * checking exists so an author is told at the keyboard instead of at 03:00 in
	 * a log nobody reads — not so the fire path can skip the question.
	 *
	 * THE STAMP
	 *
	 * When the delegation is permitted the config is returned carrying
	 * `runAsDeclaredBy: <saver>`. That field is what makes the fire-time re-check
	 * possible at all: a schedule fires unattended, so at 03:00 there is no
	 * principal in the room to check a grant against, and without a record of who
	 * asserted the delegation the only candidate left is `flow.owner` — which
	 * answers a different question and would quietly re-introduce the fallback
	 * ADR-099 removed.
	 *
	 * 🔴 The stamp is SERVER-WRITTEN on every save and never read from the
	 * request. A client can put any `runAsDeclaredBy` it likes in the POST body;
	 * overwriting it unconditionally — and STRIPPING it when the trigger names
	 * the saver — is what stops a forged value from standing in for a grant.
	 *
	 * @param array       $config  The trigger's config.
	 * @param string|null $savedBy The uid performing the save, or null when code-initiated.
	 *
	 * @return array The config, with the delegation stamp corrected.
	 *
	 * @throws \InvalidArgumentException When the saver may not delegate to the named user.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function stamp(array $config, ?string $savedBy): array {
		$runAs = trim((string)($config['runAs'] ?? ''));
		if ($this->assertsDelegation(runAs: $runAs, savedBy: $savedBy) === false) {
			// No delegation is being asserted, so no stamp may survive. A value
			// left here from a previous save — or supplied by a client that
			// noticed the field — would be read at fire time as an assertion
			// nobody made.
			unset($config[FlowTriggerValidator::CONFIG_DECLARED_BY]);

			return $config;
		}

		$request = new DelegationRequest(principal: $savedBy, actingAs: $runAs, scope: [], now: new DateTime());
		$verdict = $this->delegationVerdict(request: $request);
		if ($verdict->permitted() === true) {
			$config[FlowTriggerValidator::CONFIG_DECLARED_BY] = $savedBy;

			return $config;
		}

		throw $this->delegationRefusal(request: $request, verdict: $verdict);
	}//end stamp()

	/**
	 * Whether the saver may act as the trigger's identity.
	 *
	 * @param DelegationRequest $request The saver acting as the trigger's identity, now.
	 *
	 * @return DelegationVerdictInterface The verdict.
	 */
	private function delegationVerdict(DelegationRequest $request): DelegationVerdictInterface {
		// Only NOW does the delegation service become load-bearing, and only now
		// does a resolution failure have to fail closed. Refusing every flow save
		// because a container could not build a service most saves never touch
		// would turn an infrastructure fault into an editing outage — the same
		// reasoning that makes registry() return null rather than throw.
		$delegation = $this->delegationService(savedBy: $request->principal, runAs: $request->actingAs);

		return $delegation->verdictFor(request: $request);
	}//end delegationVerdict()

	/**
	 * The refusal of a schedule trigger whose saver may not act as its identity.
	 *
	 * @param DelegationRequest          $request The refused delegation.
	 * @param DelegationVerdictInterface $verdict Why it was refused.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private function delegationRefusal(DelegationRequest $request, DelegationVerdictInterface $verdict): InvalidArgumentException {
		// The reason is in the message because the four refusals send the author
		// to four different places — ask, wait, give up, or find an
		// administrator. "Not allowed" sends them to all four.
		return new InvalidArgumentException(
			sprintf(
				'The schedule trigger names "%s", but "%s" may not act as them (%s). %s',
				$request->actingAs,
				$request->principal,
				$verdict->reason(),
				$verdict->detail()
			)
		);
	}//end delegationRefusal()

	/**
	 * Whether a trigger asserts a delegation: it names someone other than the saving user.
	 *
	 * @param string      $runAs   The trimmed `runAs`.
	 * @param string|null $savedBy The saving user, null for a code-initiated save.
	 *
	 * @return bool True when the delegation has to be checked.
	 *
	 * @phpstan-assert-if-true string $savedBy
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function assertsDelegation(string $runAs, ?string $savedBy): bool {
		return $runAs !== '' && $savedBy !== null && $runAs !== $savedBy;
	}//end assertsDelegation()

	/**
	 * The delegation service; failing to resolve it refuses the delegation (fail closed).
	 *
	 * @param string $savedBy The saving user.
	 * @param string $runAs   The identity the trigger names.
	 *
	 * @return DelegationVerdictsInterface The service.
	 *
	 * @throws InvalidArgumentException When the service cannot be resolved.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function delegationService(string $savedBy, string $runAs): DelegationVerdictsInterface {
		try {
			return $this->container->get(DelegationVerdictsInterface::class);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowTriggerValidator] Could not resolve the delegation service; refusing the delegation: '
					. $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'savedBy' => $savedBy, 'runAs' => $runAs]
			);

			throw self::storeUnavailable(savedBy: $savedBy, runAs: $runAs);
		}//end try
	}//end delegationService()

	/**
	 * The refusal for a delegation that cannot be verified because the store is unavailable.
	 *
	 * @param string $savedBy The user saving the trigger.
	 * @param string $runAs   The identity the trigger runs as.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private static function storeUnavailable(string $savedBy, string $runAs): InvalidArgumentException {
		return new InvalidArgumentException(
			sprintf(
				'Cannot verify that "%s" may schedule runs as "%s": the delegation store is unavailable. '
				. 'The trigger has not been saved.',
				$savedBy,
				$runAs
			)
		);
	}//end storeUnavailable()
}//end class
