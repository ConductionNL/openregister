<?php

/**
 * Reads the objects an extend-references step names, as the run's acting identity.
 *
 * Split out of ExtendInputNode so the step keeps only its configuration and
 * item handling: the identity check and the audited reads live here.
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

use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * Reads the objects an extend-references step puts on its items, as the run's acting identity.
 *
 * The extend-references step resolves the identity once per run, then hands
 * every reference it finds to extend(). Reads are RBAC-bound to that identity
 * and audited as lookups.
 */
final class ExtendReferenceReader
{
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects      Object reads (RBAC-enforcing).
	 * @param IUserManager              $userManager  Resolves the acting identity.
	 * @param FlowNodePresentation      $presentation Translations for the messages.
	 * @param LookupReadInterface       $lookups      Labels the reads as lookups.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserManager $userManager,
		private readonly FlowNodePresentation $presentation,
		private readonly LookupReadInterface $lookups,
	) {
	}//end __construct()

	/**
	 * The object, or list of objects, a field's reference names.
	 *
	 * @param IUser  $owner    The acting identity.
	 * @param mixed  $value    One reference or a list of them.
	 * @param string $property The field, for the message.
	 *
	 * @return array The object, or the list of objects in the order of the references.
	 *
	 * @throws RuntimeException When a reference does not resolve for the acting identity.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function extend(IUser $owner, mixed $value, string $property): array {
		if (is_array($value) === false) {
			return $this->resolve(owner: $owner, reference: (string)$value, property: $property);
		}

		return array_map(fn ($entry): array => $this->resolve(owner: $owner, reference: (string)$entry, property: $property), $value);
	}//end extend()

	/**
	 * Read one referenced object as the acting identity.
	 *
	 * A URL names its object by its last path segment, as the endpoint rule
	 * read it.
	 *
	 * @param IUser  $owner     The acting identity.
	 * @param string $reference The uuid, id or URL.
	 * @param string $property  The field, for the message.
	 *
	 * @return array The object.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function resolve(IUser $owner, string $reference, string $property): array {
		$identifier = self::identifierOf(reference: $reference);

		try {
			$object = $this->readAs(owner: $owner, identifier: $identifier);
		} catch (Throwable $e) {
			throw new RuntimeException($this->readFailure(where: [$identifier, $property], error: $e), 0, $e);
		}

		return (array)$object->jsonSerialize();
	}//end resolve()

	/**
	 * The object identifier a reference names: itself, trimmed, or a URL's last path segment.
	 *
	 * @param string $reference The uuid, id or URL.
	 *
	 * @return string The identifier.
	 */
	private static function identifierOf(string $reference): string {
		$identifier = trim($reference);
		if (filter_var($identifier, FILTER_VALIDATE_URL) !== false) {
			$segments   = explode('/', rtrim($identifier, '/'));
			$identifier = (string)end($segments);
		}

		return $identifier;
	}//end identifierOf()

	/**
	 * Read one object as the acting identity, audited as a lookup.
	 *
	 * @param IUser  $owner      The acting identity.
	 * @param string $identifier The object's uuid or id.
	 *
	 * @return object The object.
	 *
	 * @throws Throwable When the object cannot be read or is not found.
	 */
	private function readAs(IUser $owner, string $identifier): object {
		return $this->objects->runAs(
			$owner,
			// The object is handed on to the next step, so the read is audited, as a
			// lookup: a flow step reading an object is not a person opening it.
			fn () => $this->lookups->asLookup(fn () => $this->objects->find(id: $identifier))
				?? throw new RuntimeException('Object not found')
		);
	}//end readAs()

	/**
	 * The message of a reference that could not be read.
	 *
	 * @param array{0: string, 1: string} $where The object identifier and the field it was named in.
	 * @param Throwable                   $error Why the read failed.
	 *
	 * @return string The translated message.
	 */
	private function readFailure(array $where, Throwable $error): string {
		return $this->presentation->l10n->t(
			'The extend-references step could not read object "%1$s" in field "%2$s": %3$s',
			[$where[0], $where[1], $error->getMessage()]
		);
	}//end readFailure()

	/**
	 * The run's acting identity, whose rights bound the reads.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The acting identity.
	 *
	 * @throws RuntimeException When the run names no usable, enabled account.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function owner(array $context): IUser {
		return $this->enabledUser(uid: $this->runAsUid(context: $context));
	}//end resolveOwner()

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
