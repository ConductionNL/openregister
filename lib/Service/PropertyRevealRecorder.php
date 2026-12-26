<?php

/**
 * Property Reveal Recorder
 *
 * Records which audited protected properties a read revealed to the signed-in user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\Rbac\PropertyReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Records a reveal of an audited protected property, never blocking the read.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
 */
final class PropertyRevealRecorder {

	/**
	 * Constructor.
	 *
	 * @param IUserSession         $userSession The signed-in user.
	 * @param LoggerInterface      $logger      Logger for a reveal that could not be recorded.
	 * @param RevealCollector|null $reveals     Records the reveals; null records nothing.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?RevealCollector $reveals = null,
	) {
	}//end __construct()

	/**
	 * Record the reveal of one governed property the caller may read, when it is audited.
	 *
	 * @param SchemaProperty       $property The schema and the property name.
	 * @param array<string, mixed> $object   The object the value is read from.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	public function recordRead(SchemaProperty $property, array $object): void {
		$authorization = (new PropertyAuthorization())->forProperty(properties: $property->schema->getProperties(), propertyName: $property->name);
		$read = new ProtectedPropertyRead(schema: $property->schema, property: $property->name, authorization: $authorization, object: $object);
		$this->record(read: $read);
	}//end recordRead()

	/**
	 * Count the reveals an administrator's read bypassed the filter for, when a process-wide count is running.
	 *
	 * @param array<int|string, mixed> $authorizations The authorization block per governed property name.
	 * @param array<string, mixed>     $object         The object the values are read from.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
	 */
	public function countBypassed(array $authorizations, array $object): void {
		if ($this->reveals?->inProcess() !== true) {
			return;
		}

		$revealed = 0;
		foreach ($authorizations as $propertyName => $authorization) {
			if (array_key_exists($propertyName, $object) === true && $this->isAudited(authorization: $authorization) === true) {
				$revealed++;
			}
		}

		$this->reveals->countProcessReveals(revealed: $revealed);
	}//end countBypassed()

	/**
	 * Record a reveal, when the property asked for one.
	 *
	 * Never throws and never blocks the read. An audit that can refuse to show
	 * somebody a field they are entitled to see is an availability bug wearing
	 * a compliance badge, and this collector holds rows in memory: the failure
	 * it could plausibly have is running out of them, which must not cost the
	 * reader their page.
	 *
	 * @param ProtectedPropertyRead $read The property that survived the read filter, with its block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
	 */
	public function record(ProtectedPropertyRead $read): void {
		if ($this->isAudited(authorization: $read->authorization) === false) {
			return;
		}

		try {
			$this->writeReveal(read: $read);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[PropertyRbacHandler] Could not record a reveal; the read is unaffected',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $read->property, 'error' => $e->getMessage()]
			);
		}
	}//end record()

	/**
	 * Write one reveal row for the signed-in user.
	 *
	 * @param ProtectedPropertyRead $read The property read that kept its value.
	 *
	 * @return void
	 */
	private function writeReveal(ProtectedPropertyRead $read): void {
		$userId     = (string)$this->userSession->getUser()?->getUID();
		$objectUuid = $this->objectUuid(object: $read->object);
		$this->reveals?->recordReveal(
			reveal: new PropertyReveal(userId: $userId, objectUuid: $objectUuid, property: $read->property, schemaId: $read->schema->getId())
		);
	}//end writeReveal()

	/**
	 * Whether a surviving property's reveal is to be recorded.
	 *
	 * @param mixed $authorization The property's authorization block.
	 *
	 * @return bool True when a collector is wired and the block asks for an audit.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
	 */
	public function isAudited(mixed $authorization): bool {
		// An explicit-reveal property is masked unless granted, and the
		// ExplicitRevealMasker records the granted reveal itself.
		if ($this->reveals === null || is_array($authorization) === false || ExplicitRevealRules::isExplicitRules(rules: $authorization) === true) {
			return false;
		}

		return $this->reveals->isAudited(propertyRules: $authorization);
	}//end isAudited()

	/**
	 * The object's id as a reveal names it.
	 *
	 * @param array<string, mixed> $object The object being read.
	 *
	 * @return string The id, uuid or `@self.id`, else the empty string.
	 */
	private function objectUuid(array $object): string {
		return (string)($object['id'] ?? ($object['uuid'] ?? ($object['@self']['id'] ?? '')));
	}//end objectUuid()
}//end class
