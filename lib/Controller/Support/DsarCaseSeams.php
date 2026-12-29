<?php

/**
 * OpenRegister dsar case domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyResult;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolverInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateResult;

/**
 * Runs the identity-verify and regulator-escalate seams a case's policy pack selects.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final class DsarCaseSeams {
	/**
	 * Constructor.
	 *
	 * @param DsarPolicyPackResolverInterface    $packResolver      Resolves the case's active pack seam selectors.
	 * @param IdentityVerifyRegistryInterface    $identityRegistry  Identity-verify seam registry (fail-closed).
	 * @param RegulatorEscalateRegistryInterface $regulatorRegistry Regulator-escalate seam registry (fail-closed).
	 */
	public function __construct(
		private readonly DsarPolicyPackResolverInterface $packResolver,
		private readonly IdentityVerifyRegistryInterface $identityRegistry,
		private readonly RegulatorEscalateRegistryInterface $regulatorRegistry,
	) {
	}//end __construct()

	/**
	 * Run the identity-verify provider the case's active pack selects.
	 *
	 * @param string               $caseUuid The case uuid.
	 * @param array<string, mixed> $data     The case data.
	 *
	 * @return IdentityVerifyResult The three-state outcome.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function verifiedIdentity(string $caseUuid, array $data): IdentityVerifyResult {
		$selectorId = $this->packResolver->identityVerifyProviderId(case: $data);
		$provider = $this->identityRegistry->resolve(selectorId: $selectorId);

		return $provider->verify(caseUuid: $caseUuid, case: $data);
	}//end verifiedIdentity()

	/**
	 * Run the regulator-escalate provider the case's active pack selects.
	 *
	 * @param string               $caseUuid The case uuid.
	 * @param array<string, mixed> $data     The case data.
	 *
	 * @return RegulatorEscalateResult The escalation outcome.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function escalation(string $caseUuid, array $data): RegulatorEscalateResult {
		$selectorId = $this->packResolver->regulatorEscalateProviderId(case: $data);
		$provider = $this->regulatorRegistry->resolve(selectorId: $selectorId);

		return $provider->escalate(caseUuid: $caseUuid, case: $data);
	}//end escalation()

	/**
	 * The case data with the escalation outcome recorded, and its reference when escalated.
	 *
	 * @param array<string, mixed>    $data   The case data.
	 * @param RegulatorEscalateResult $result The escalation outcome.
	 *
	 * @return array<string, mixed> The case data to save.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function withEscalation(array $data, RegulatorEscalateResult $result): array {
		$data['regulatorEscalation'] = $result->toArray();
		if ($result->isEscalated() === true && $result->getReference() !== '') {
			$data['regulatorReference'] = $result->getReference();
		}

		return $data;
	}//end withEscalation()
}//end class
