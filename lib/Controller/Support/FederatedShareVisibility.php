<?php

/**
 * Which records a federated share serves, and how
 *
 * The organisation, recipient-deny and confidentiality filter a share applies
 * to every record it serves, and the rendering it sends (creator-readable
 * properties for an object-scope share, only the parts the share declares).
 * Split out of FederationController with FederatedShareReach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\Federation\ShareCrosses;
use OCA\OpenRegister\Service\Federation\ShareFields;

/**
 * The visibility filter and rendering of a federated share.
 *
 * @spec openspec/specs/federation/spec.md
 */
final class FederatedShareVisibility {
	/**
	 * Confidentiality values treated as public (servable through a schema share).
	 *
	 * The empty string is present deliberately: an object that never had a
	 * confidentiality set is public. That is also why reading the WRONG
	 * property name fails OPEN rather than closed — see CONFIDENTIALITY_KEYS.
	 *
	 * @var string[]
	 */
	private const PUBLIC_CONFIDENTIALITY = ['', 'openbaar', 'public', 'open'];

	/**
	 * Every property name under which this one concept is stored.
	 *
	 * One concept, three spellings, written by three different producers:
	 *
	 *   - `confidentiality`              — what this controller has always read;
	 *   - `confidentialityLevel`         — what the ZGW migration mapping pack
	 *                                      writes (SeedZgwZakenMigrationPack maps
	 *                                      `/vertrouwelijkheidaanduiding` to it);
	 *   - `vertrouwelijkheidaanduiding`  — the ZGW/GGM schema property itself.
	 *
	 * Reading only the first is not a cosmetic miss. `?? ''` yields the empty
	 * string for an object that stores its level under either of the other two,
	 * and the empty string is in PUBLIC_CONFIDENTIALITY above — so an object
	 * marked `zeer_geheim` under a name this guard did not read was served as
	 * public. The guard failed OPEN on a vocabulary mismatch.
	 *
	 * Ordered most- to least-canonical; the first key actually present wins.
	 * Adding a spelling here is safe, removing one is not.
	 *
	 * @var string[]
	 */
	private const CONFIDENTIALITY_KEYS = [
		'confidentiality',
		'confidentialityLevel',
		'vertrouwelijkheidaanduiding',
	];

	/**
	 * Lets a deny keep an object from the share's recipient.
	 *
	 * @var RemoteRecipientGate
	 */
	private readonly RemoteRecipientGate $remoteRecipients;

	/**
	 * Keeps an object-scope share to the properties its creator may read.
	 *
	 * @var SharedObjectPropertiesInterface
	 */
	private readonly SharedObjectPropertiesInterface $creatorProperties;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller's collaborators.
	 */
	public function __construct(FederationControllerServices $services) {
		$this->remoteRecipients  = $services->remoteRecipients;
		$this->creatorProperties = $services->creatorProperties;
	}//end __construct()

	/**
	 * The records a share may serve, rendered.
	 *
	 * Organisation guard: a record is served only when its own organisation
	 * field equals the share's (both empty counts as equal, so a share without
	 * an organisation serves only records without one). The rendered
	 * `@self.organisation` is not used: `jsonSerialize()` lets a data
	 * `@self.organisation` override the record's, and a plain data
	 * `organisation` property is not record metadata at all. Anything that is
	 * not a record is not served.
	 *
	 * Confidentiality guard: register/schema/query shares never serve an object
	 * marked confidential; object-scope shares serve exactly the one object the
	 * sharer chose, with only the properties the sharer may read.
	 *
	 * @param array<int, mixed> $objects The records found.
	 * @param FederatedShare    $share   The share being served.
	 *
	 * @return array<int, array<string, mixed>> The visible records, rendered.
	 *
	 * @spec openspec/specs/federation/spec.md
	 */
	public function visible(array $objects, FederatedShare $share): array {
		$visible = [];
		foreach ($objects as $object) {
			$rendered = $this->visibleRendering(object: $object, share: $share);
			if ($rendered !== null) {
				$visible[] = $rendered;
			}
		}

		return $visible;
	}//end visible()

	/**
	 * One record rendered for the share, or null when the share may not serve it.
	 *
	 * @param mixed          $object A record found.
	 * @param FederatedShare $share  The share being served.
	 *
	 * @return array<string, mixed>|null The rendered record, or null.
	 */
	private function visibleRendering(mixed $object, FederatedShare $share): ?array {
		if ($this->sameOrganisation(object: $object, share: $share) === false) {
			return null;
		}

		// The recipient is a principal: a deny that takes `read` from it
		// keeps the object at home (REQ-PCF-001, design D-1).
		if ($this->remoteRecipients->refuses(share: $share, act: new RecipientAct(object: $object, verb: 'read')) === true) {
			return null;
		}

		$rendered = $this->rendered(share: $share, object: $object);
		if ($this->confidentialityServes(rendered: $rendered, share: $share) === false) {
			return null;
		}

		return $rendered;
	}//end visibleRendering()

	/**
	 * Whether the share may serve a record of this confidentiality: an object-scope share serves the one
	 * object the sharer chose, every other scope only public records.
	 *
	 * @param array<string, mixed> $rendered The rendered record.
	 * @param FederatedShare       $share    The share being served.
	 *
	 * @return bool True when the share may serve it.
	 */
	private function confidentialityServes(array $rendered, FederatedShare $share): bool {
		return $share->getScope() === 'object'
			|| in_array($this->readConfidentiality(object: $rendered), self::PUBLIC_CONFIDENTIALITY, true) === true;
	}//end confidentialityServes()

	/**
	 * Whether this is a record whose own organisation field equals the share's (both empty counts as equal).
	 *
	 * @param mixed          $object A record found.
	 * @param FederatedShare $share  The share being served.
	 *
	 * @return bool True for a record of the share's organisation.
	 *
	 * @psalm-assert-if-true ObjectEntity $object
	 */
	private function sameOrganisation(mixed $object, FederatedShare $share): bool {
		return $object instanceof ObjectEntity
			&& (string)$object->getOrganisation() === (string)$share->getOrganisation();
	}//end sameOrganisation()

	/**
	 * An object as a share serves it: an object-scope share keeps to the properties its creator may read,
	 * and every share sends only the parts it declares.
	 *
	 * @param FederatedShare $share  The share being served.
	 * @param ObjectEntity   $object The object.
	 *
	 * @return array<string, mixed> The rendered object.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ShareCrosses and ShareFields are stateless helpers over their arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/federation/spec.md
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	public function rendered(FederatedShare $share, ObjectEntity $object): array {
		$rendered = $object->jsonSerialize();
		if ($share->getScope() === 'object') {
			$rendered = $this->creatorProperties->readable(share: $share, object: $object, rendered: $rendered);
		}

		// Only the fields the share names (REQ-FSE-006), and only what it declares crosses (REQ-PCF-002).
		$rendered = ShareFields::shape(rendered: $rendered, fields: ShareFields::of(share: $share));

		return ShareCrosses::shape(rendered: $rendered, crosses: ShareCrosses::of(share: $share));
	}//end rendered()

	/**
	 * Read an object's confidentiality under any of its known property names.
	 *
	 * Returns the lowercased value of the FIRST key in CONFIDENTIALITY_KEYS that
	 * is present and non-empty, or '' when the object genuinely carries none.
	 *
	 * "Present and non-empty", not merely present: a schema sync can add an
	 * empty column for a property before anything writes to it, and an empty
	 * `confidentiality` sitting in front of a populated `confidentialityLevel`
	 * would reinstate exactly the fail-open this method exists to close.
	 *
	 * @param array<string, mixed> $object The rendered object.
	 *
	 * @return string Lowercased confidentiality, or '' when none is set.
	 *
	 * @spec openspec/specs/federation/spec.md
	 */
	private function readConfidentiality(array $object): string {
		foreach (self::CONFIDENTIALITY_KEYS as $key) {
			$value = strtolower(trim((string)($object[$key] ?? '')));
			if ($value !== '') {
				return $value;
			}
		}

		return '';
	}//end readConfidentiality()
}//end class
