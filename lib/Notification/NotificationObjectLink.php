<?php

/**
 * NotificationObjectLink — the absolute link to the object a notification names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notification;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;

/**
 * Builds the link to the object an object notification is about.
 *
 * The owning app's detail page from the deep link registry when an app
 * claimed the schema, else OpenRegister's object view. Built by
 * AnnotationNotifier and never handed out of it.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
 */
final class NotificationObjectLink {
	/**
	 * Object data read for a property placeholder, keyed by register and uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objectDataCache = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectDeepLinks $links The URL generator, the owning app's detail route and the object reader.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	public function __construct(
		private readonly ObjectDeepLinks $links,
	) {
	}//end __construct()

	/**
	 * The absolute link to the object a notification is about.
	 *
	 * The owning app's detail page from the deep link registry when an app
	 * claimed the schema (pipelinq: `/apps/pipelinq/clients/{uuid}`), else
	 * OpenRegister's object view. Null when the notification does not name a
	 * register, a schema and an object.
	 *
	 * @param array<string,mixed> $params Subject parameters from the notification.
	 *
	 * @return string|null The absolute link, or null.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	public function of(array $params): ?string {
		$ref = self::objectRefOf(params: $params);
		if ($ref === null) {
			return null;
		}

		$owned = $this->resolveOwnedLink(ref: $ref);
		if ($owned !== null) {
			return $owned;
		}

		// OpenRegister runs in history mode: its object view is
		// objects/{register}/{schema}/{uuid}. The old #/registers/... hash
		// opened the dashboard (cloud check, 9 October 2026).
		return $this->links->urls->linkToRouteAbsolute('openregister.dashboard.page')
			. sprintf('objects/%s/%s/%s', rawurlencode((string)$ref->register), rawurlencode((string)$ref->schema), rawurlencode($ref->id));
	}//end of()

	/**
	 * The object a notification names, or null when it lacks the register, the schema or the object.
	 *
	 * @param array<string,mixed> $params Subject parameters from the notification.
	 *
	 * @return ObjectRef|null
	 */
	private static function objectRefOf(array $params): ?ObjectRef {
		$ref = new ObjectRef(
			register: self::paramText(params: $params, key: 'registerId'),
			schema: self::paramText(params: $params, key: 'schemaId'),
			id: self::paramText(params: $params, key: 'objectUuid')
		);
		if (in_array('', [$ref->register, $ref->schema, $ref->id], true) === true) {
			return null;
		}

		return $ref;
	}//end objectRefOf()

	/**
	 * One subject parameter as text, empty when absent.
	 *
	 * @param array<string,mixed> $params Subject parameters from the notification.
	 * @param string              $key    The parameter.
	 *
	 * @return string
	 */
	private static function paramText(array $params, string $key): string {
		return (string)($params[$key] ?? '');
	}//end paramText()

	/**
	 * The owning app's absolute detail link from the deep link registry, or null.
	 *
	 * @param ObjectRef $ref The register id, schema id and object uuid, as the notification carries them.
	 *
	 * @return string|null The absolute link, or null when no app claimed the schema.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	private function resolveOwnedLink(ObjectRef $ref): ?string {
		if ($this->canResolve(ref: $ref) === false) {
			return null;
		}

		$owned = $this->claimedUrl(ref: $ref);
		if ((string)$owned === '' || $this->hasPlaceholder(url: $owned) === true) {
			return null;
		}

		return $this->absolute(url: $owned);
	}//end resolveOwnedLink()

	/**
	 * Whether the deep link registry can be asked: it is wired and the register and schema are ids.
	 *
	 * @param ObjectRef $ref The object.
	 *
	 * @return bool
	 */
	private function canResolve(ObjectRef $ref): bool {
		return $this->links->resolver !== null && is_numeric($ref->register) === true && is_numeric($ref->schema) === true;
	}//end canResolve()

	/**
	 * The detail route the owning app claims for the object, resolved on the object's own data when it names a property.
	 *
	 * @param ObjectRef $ref The object.
	 *
	 * @return string|null The route, or null when no app claimed the schema.
	 */
	private function claimedUrl(ObjectRef $ref): ?string {
		$owned = $this->links->resolver->resolveUrl(
			registerId: (int)$ref->register,
			schemaId: (int)$ref->schema,
			objectData: ['uuid' => $ref->id, 'id' => $ref->id]
		);
		if ($owned !== null && $this->hasPlaceholder(url: $owned) === true) {
			// The route names a property (planninq: /projects/{project}?task={uuid}):
			// resolve again on the object's own data, read as the recipient.
			$owned = $this->links->resolver->resolveUrl(
				registerId: (int)$ref->register,
				schemaId: (int)$ref->schema,
				objectData: ($this->objectData(ref: $ref) + ['uuid' => $ref->id, 'id' => $ref->id])
			);
		}

		return $owned;
	}//end claimedUrl()

	/**
	 * A link made absolute, unless it already is.
	 *
	 * @param string $url The link.
	 *
	 * @return string
	 */
	private function absolute(string $url): string {
		if (preg_match('#^https?://#', $url) === 1) {
			return $url;
		}

		return $this->links->urls->getAbsoluteURL($url);
	}//end absolute()

	/**
	 * Whether a resolved route still holds a `{placeholder}`.
	 *
	 * @param string $url The resolved route.
	 *
	 * @return bool True when a placeholder is left.
	 */
	private function hasPlaceholder(string $url): bool {
		return preg_match('/\{[A-Za-z_][A-Za-z0-9_]*\}/', $url) === 1;
	}//end hasPlaceholder()

	/**
	 * The object's own data, read with the recipient's rights, or [] when it cannot be read.
	 *
	 * Read once per object per request: a notification list can name the same object often.
	 *
	 * @param ObjectRef $ref The register id, schema id and object uuid.
	 *
	 * @return array<string,mixed> The object's properties, or [].
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	private function objectData(ObjectRef $ref): array {
		if ($this->links->objects === null) {
			return [];
		}

		$key = $ref->register . '/' . $ref->id;
		if (array_key_exists($key, $this->objectDataCache) === true) {
			return $this->objectDataCache[$key];
		}

		$data = [];
		try {
			$found = $this->links->objects->findAcrossAllSources(identifier: $ref->id, registerIdScope: (int)$ref->register);
			$data = $found['object']->getObject();
		} catch (\Throwable) {
			// Gone, or not readable for this recipient: the link falls back to Open Register's object view.
			$data = [];
		}

		$this->objectDataCache[$key] = $data;
		return $data;
	}//end objectData()
}//end class
