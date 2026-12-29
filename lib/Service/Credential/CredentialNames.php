<?php

/**
 * CredentialNames — turns a credential reference that is a name into the credential's uuid.
 *
 * A configuration names a credential (`credentialRef: "jira-cloud-webhook-secret"`) because
 * its uuid differs per installation. The brokered credential schema has no slug, so a name
 * never resolves through the object lookup. This class finds the credentials with exactly
 * that name and keeps the ones the caller is admitted to. Exactly one: its uuid. None: the
 * reference unchanged, so the caller's own "not found" refusal follows. More than one: a
 * refusal, because a name that means two credentials must never pick one silently.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Throwable;

/**
 * Resolves a credential name to the uuid of the one credential the caller may use.
 *
 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
 */
final class CredentialNames {
	/**
	 * A credential uuid, which is never looked up as a name.
	 */
	private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Searches the brokered credentials.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The uuid a reference stands for.
	 *
	 * @param string                 $ref          A credential uuid or name.
	 * @param bool                   $multitenancy Whether the search stays in the session's organisation.
	 * @param callable(string): bool $admits       Whether the caller is admitted to the credential with this uuid.
	 *
	 * @return string The uuid of the one admitted credential with that name, or the reference unchanged.
	 *
	 * @throws CredentialAccessDeniedException When more than one admitted credential has that name.
	 *
	 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
	 */
	public function uuidOf(string $ref, bool $multitenancy, callable $admits): string {
		$name = trim($ref);
		if ($name === '' || preg_match(self::UUID_PATTERN, $name) === 1) {
			return $ref;
		}

		$admitted = array_values(array_filter($this->uuidsNamed(name: $name, multitenancy: $multitenancy), $admits));
		if (count($admitted) > 1) {
			throw new CredentialAccessDeniedException(message: 'Request not permitted');
		}

		return ($admitted[0] ?? $ref);
	}//end uuidOf()

	/**
	 * The uuids of the credentials whose name is exactly the given one.
	 *
	 * @param string $name         The name.
	 * @param bool   $multitenancy Whether the search stays in the session's organisation.
	 *
	 * @return list<string>
	 */
	private function uuidsNamed(string $name, bool $multitenancy): array {
		$uuids = [];
		foreach ($this->foundByName(name: $name, multitenancy: $multitenancy) as $object) {
			$uuid = self::uuidIfNamed(object: $object, name: $name);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		return array_values(array_unique($uuids));
	}//end uuidsNamed()

	/**
	 * The credentials the search finds under a name; none when the search fails or answers something else.
	 *
	 * @param string $name         The name.
	 * @param bool   $multitenancy Whether the search stays in the session's organisation.
	 *
	 * @return array<mixed>
	 */
	private function foundByName(string $name, bool $multitenancy): array {
		try {
			$found = $this->objectService->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA),
				filters: ['name' => $name], _rbac: false, _multitenancy: $multitenancy
			);
		} catch (Throwable) {
			return [];
		}

		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end foundByName()

	/**
	 * The uuid of a found credential whose name is exactly the given one.
	 *
	 * @param mixed  $object One search result.
	 * @param string $name   The name.
	 *
	 * @return string|null The uuid, or null for another kind of result, another name or a blank uuid.
	 */
	private static function uuidIfNamed(mixed $object, string $name): string|null {
		if ($object instanceof ObjectEntity === false) {
			return null;
		}

		$uuid = (string) $object->getUuid();
		if (($object->getObject()['name'] ?? null) !== $name || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidIfNamed()
}//end class
