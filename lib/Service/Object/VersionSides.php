<?php

/**
 * The object data of one side of a version comparison.
 *
 * A side is named the way a reader names a version: `main` (or nothing) for
 * the published object as it is now, a semantic version such as `1.0.4` or an
 * audit trail id such as `87` for a historical state rebuilt from the audit
 * trail, and anything else for the key of a named draft the reader may see.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use Throwable;

/**
 * Resolves a version name to the object data at that version.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
class VersionSides {

	/**
	 * The names that mean the published object as it is now.
	 */
	public const CURRENT = ['', 'main', 'current', 'published'];

	/**
	 * Constructor.
	 *
	 * @param DraftService     $drafts  The named drafts and who may see them.
	 * @param AuditReaderInterface $history Rebuilds an object at a point in its audit trail.
	 */
	public function __construct(
		private readonly DraftService $drafts,
		private readonly AuditReaderInterface $history,
	) {
	}//end __construct()

	/**
	 * The object data at the named version, or null when the reader has no such version.
	 *
	 * @param DraftAccess $access The object, its schema and the reader.
	 * @param string      $name   The version: `main`, a semantic version, an audit trail id or a draft key.
	 *
	 * @return array<string, mixed>|null The object data, or null.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function dataAt(DraftAccess $access, string $name): ?array {
		$name = trim($name);
		if (in_array($name, self::CURRENT, true) === true) {
			return $access->object->getObject();
		}

		if (self::isHistorical(name: $name) === true) {
			return $this->historical(access: $access, name: $name);
		}

		$draft = $this->drafts->find(access: $access, key: $name);
		if ($draft === null) {
			return null;
		}

		return $this->drafts->merged(object: $access->object, draft: $draft);
	}//end dataAt()

	/**
	 * Whether a name is a semantic version or an audit trail id rather than a draft key.
	 *
	 * @param string $name The version name.
	 *
	 * @return bool True for `1.0.4` or `87`.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public static function isHistorical(string $name): bool {
		return preg_match(pattern: '/^(\d+|\d+\.\d+\.\d+)$/', subject: $name) === 1;
	}//end isHistorical()

	/**
	 * The object data rebuilt at a version or audit trail entry, or null when the trail has no such point.
	 *
	 * @param DraftAccess $access The object.
	 * @param string      $name   A semantic version or an audit trail id.
	 *
	 * @return array<string, mixed>|null The object data, or null.
	 */
	private function historical(DraftAccess $access, string $name): ?array {
		try {
			$options = new RevertOptions(until: $name, overwriteVersion: true);

			return $this->history->revertObjectWith(identifier: clone $access->object, options: $options)->getObject();
		} catch (Throwable) {
			return $this->atNewestEntry(access: $access, name: $name);
		}
	}//end historical()

	/**
	 * The object as it is now when the named point is its newest audit trail entry, else null.
	 *
	 * The trail has nothing to undo after its newest entry, so rebuilding at it finds no
	 * entries; the state at that point is the object as it is now.
	 *
	 * @param DraftAccess $access The object.
	 * @param string      $name   A semantic version or an audit trail id.
	 *
	 * @return array<string, mixed>|null The object data, or null when the point is not the newest entry.
	 */
	private function atNewestEntry(DraftAccess $access, string $name): ?array {
		$newest = ($this->history->findByObjectUntil(objectUuid: (string) $access->object->getUuid())[0] ?? null);
		if ($newest === null || in_array($name, [(string) $newest->getId(), (string) $newest->getVersion()], true) === false) {
			return null;
		}

		return $access->object->getObject();
	}//end atNewestEntry()
}//end class
