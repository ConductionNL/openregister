<?php

/**
 * The write path for the controls an administrator may change, and the floors
 * they declared.
 *
 * Every write goes through the guard first and the audit trail afterwards, in
 * that order, whichever way the guard decides. A refused weakening is recorded
 * too: "somebody tried to take the lockout down to sixty seconds on Friday
 * afternoon" is the row a security officer most wants and the one a
 * success-only trail cannot hold.
 *
 * 🔴 AN UNKNOWN CONTROL IS REFUSED, NEVER STORED. Storing a floor for a control
 * nothing reports gives an administrator a floor that is never checked, and it
 * reads on the settings page exactly like one that is.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\HardeningChange as HardeningAuditChange;
use Throwable;

/**
 * Applies a change to the administered controls and to the declared floors.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 */
class HardeningSettingsService implements HardeningSettingsServiceInterface {

	/**
	 * The declared controls' baselines and comparators.
	 *
	 * @var HardeningControlCatalogue
	 */
	private readonly HardeningControlCatalogue $catalogue;

	/**
	 * Constructor.
	 *
	 * @param HardeningFloorGuard $guard   Refuses a change that would weaken a control.
	 * @param HardeningPosture    $posture What is in force now, the stored settings, their audit trail and the log.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HardeningFloorGuard $guard,
		private readonly HardeningPosture $posture,
	) {
		$this->catalogue = new HardeningControlCatalogue();

	}//end __construct()

	/**
	 * Change one administered control.
	 *
	 * @param string $control The control identifier.
	 * @param int $value The value asked for.
	 *
	 * @return int The value now in force.
	 *
	 * @throws InvalidArgumentException When the control is not one this instance administers.
	 * @throws HardeningFloorException When the value would weaken the control below its floor.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	#[\Override]
	public function setControl(string $control, int $value): int {
		if (isset(HardeningPolicy::CONTROLS[$control]) === false || $control === 'origins.allowlistEntries') {
			throw new InvalidArgumentException('This instance does not administer ' . $control . '.');
		}

		$change = new HardeningChange(control: $control, before: $this->posture->policy->administered(control: $control), after: $value);
		$this->assertOrRecordRefusal(
			change: $change,
			assertion: fn () => $this->guard->assertValue(control: $control, proposed: $value)
		);

		[$key] = HardeningPolicy::CONTROLS[$control];
		$this->posture->store->appConfig->setValueInt(HardeningPolicy::APP_ID, $key, $value);
		$this->record(change: $change);

		return $value;

	}//end setControl()

	/**
	 * Replace the origin allowlist.
	 *
	 * @param array<int, string> $origins The origins a browser may read a public answer from.
	 *
	 * @return array<int, string> The allowlist now in force.
	 *
	 * @throws InvalidArgumentException When an entry is not a bare scheme, host and port.
	 * @throws HardeningFloorException When emptying the list would cross the declared floor.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	#[\Override]
	public function setAllowedOrigins(array $origins): array {
		$cleaned = $this->cleanedOrigins(origins: $origins);

		$change = new HardeningChange(control: 'origins.allowlistEntries', before: $this->posture->policy->allowedOrigins(), after: $cleaned);
		$this->assertOrRecordRefusal(
			change: $change,
			assertion: fn () => $this->guard->assertValue(control: 'origins.allowlistEntries', proposed: count($cleaned))
		);

		$this->posture->store->appConfig->setValueString(HardeningPolicy::APP_ID, HardeningPolicy::ORIGINS_KEY, implode(',', $cleaned));
		$this->record(change: $change);

		return $cleaned;

	}//end setAllowedOrigins()

	/**
	 * Replace the address allowlist of one surface.
	 *
	 * Every entry must be one address or one CIDR range; a list holding
	 * anything else is refused whole rather than stored with the bad entry
	 * dropped, because a dropped entry is somebody locked out without being
	 * told. A list that would refuse the address the change itself comes from
	 * is refused as well: the change arrives through the administration API,
	 * which sits on both surfaces, so such a list would lock its own author
	 * out. Both the change and a refusal are recorded in the audit trail.
	 *
	 * @param string            $surface          `admin` or `api`.
	 * @param array<int, mixed> $entries          Addresses and CIDR ranges; an empty list unbinds the surface.
	 * @param string            $requesterAddress The address the change comes from.
	 *
	 * @return array<int, string> The allowlist now in force.
	 *
	 * @throws InvalidArgumentException When the surface is unknown, an entry is not an address or range,
	 *                                  or the list would refuse the address the change comes from.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	#[\Override]
	public function setAddressAllowlist(string $surface, array $entries, string $requesterAddress): array {
		$key     = self::addressKey(surface: $surface);
		$cleaned = self::cleanedAddresses(entries: $entries);
		$before  = $this->posture->policy->addressAllowlist(surface: $surface);
		$change  = new HardeningChange(control: ('addresses.'.$surface), before: $before, after: $cleaned);

		if ($cleaned !== [] && AddressAllowlist::contains(entries: $cleaned, address: $requesterAddress) === false) {
			$refusal = 'This allowlist would refuse the address this change comes from; add it, or a range holding it, first.';
			$this->record(change: $change, refusal: $refusal);
			throw new InvalidArgumentException($refusal);
		}

		$this->posture->store->appConfig->setValueString(HardeningPolicy::APP_ID, $key, implode(',', $cleaned));
		$this->record(change: $change);

		return $cleaned;
	}//end setAddressAllowlist()

	/**
	 * The app config key of a surface's address allowlist.
	 *
	 * @param string $surface The surface: admin or api.
	 *
	 * @return string The key.
	 *
	 * @throws InvalidArgumentException When the surface keeps no address allowlist.
	 */
	private static function addressKey(string $surface): string {
		$key = (HardeningPolicy::ADDRESS_KEYS[$surface] ?? null);
		if ($key === null) {
			throw new InvalidArgumentException('An address allowlist is kept for the admin and the api surface only.');
		}

		return $key;
	}//end addressKey()

	/**
	 * The submitted addresses trimmed and lowercased, blanks dropped, each once in order.
	 *
	 * @param array<int, mixed> $entries The submitted entries.
	 *
	 * @return array<int, string> The cleaned entries.
	 *
	 * @throws InvalidArgumentException When an entry is not text or not an address or range.
	 */
	private static function cleanedAddresses(array $entries): array {
		$cleaned = [];
		foreach ($entries as $candidate) {
			$entry = self::cleanedAddress(candidate: $candidate);
			if ($entry === '') {
				continue;
			}

			if (in_array($entry, $cleaned, true) === false) {
				$cleaned[] = $entry;
			}
		}

		return $cleaned;
	}//end cleanedAddresses()

	/**
	 * One submitted address trimmed and lowercased; '' for a blank one.
	 *
	 * @param mixed $candidate The submitted entry.
	 *
	 * @return string The cleaned entry.
	 *
	 * @throws InvalidArgumentException When it is not text or not an address or range.
	 */
	private static function cleanedAddress(mixed $candidate): string {
		if (is_string($candidate) === false) {
			throw new InvalidArgumentException('An address must be written out as text.');
		}

		$entry = strtolower(trim($candidate));
		if ($entry !== '' && AddressAllowlist::isValidEntry(entry: $entry) === false) {
			throw new InvalidArgumentException('Each entry must be an address or a range in CIDR notation, such as 192.0.2.0/24.');
		}

		return $entry;
	}//end cleanedAddress()

	/**
	 * The submitted origins normalised, blanks dropped, each once in order.
	 *
	 * @param array<int, mixed> $origins The submitted origins.
	 *
	 * @return array<int, string> The cleaned origins.
	 *
	 * @throws InvalidArgumentException When an origin is not text or not an origin.
	 */
	private function cleanedOrigins(array $origins): array {
		$cleaned = [];
		foreach ($origins as $candidate) {
			if (is_string($candidate) === false) {
				throw new InvalidArgumentException('An origin must be written out as text.');
			}

			$origin = self::normaliseOrigin(origin: $candidate);
			if ($origin !== '' && in_array($origin, $cleaned, true) === false) {
				$cleaned[] = $origin;
			}
		}

		return $cleaned;
	}//end cleanedOrigins()

	/**
	 * Run a floor assertion; a refusal is recorded against the change and thrown on.
	 *
	 * @param HardeningChange $change    The change being made.
	 * @param callable        $assertion The guard's assertion for it.
	 *
	 * @return void
	 *
	 * @throws HardeningFloorException When the change would go below a floor.
	 */
	private function assertOrRecordRefusal(HardeningChange $change, callable $assertion): void {
		try {
			$assertion();
		} catch (HardeningFloorException $refusal) {
			$this->record(change: $change, refusal: $refusal->getMessage());
			throw $refusal;
		}
	}//end assertOrRecordRefusal()

	/**
	 * Declare a floor for one control.
	 *
	 * @param string $control The control identifier.
	 * @param int $floor The floor asked for.
	 *
	 * @return int The floor now in force.
	 *
	 * @throws InvalidArgumentException When the control is not one this instance reports.
	 * @throws HardeningFloorException When the floor would be weaker than the shipped baseline.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The catalogue is a constant and its readers are
	 * pure functions over it. Injecting a stateless lookup would add a constructor argument
	 * to every caller and change nothing about what the lookup can answer.
	 */
	#[\Override]
	public function setFloor(string $control, int $floor): int {
		if ($this->catalogue->isKnown(control: $control) === false) {
			throw new InvalidArgumentException('This instance does not report ' . $control . '.');
		}

		$change = new HardeningChange(control: ($control . '.floor'), before: $this->posture->policy->floor(control: $control), after: $floor);
		$this->assertOrRecordRefusal(
			change: $change,
			assertion: fn () => $this->guard->assertFloor(control: $control, proposed: $floor)
		);

		$this->storeFloor(control: $control, floor: $floor);
		$this->record(change: $change);

		return $floor;

	}//end setFloor()

	/**
	 * Store one control's floor among the declared floors.
	 *
	 * @param string $control The control.
	 * @param int    $floor   Its floor.
	 *
	 * @return void
	 */
	private function storeFloor(string $control, int $floor): void {
		$declared = $this->posture->policy->declaredFloors();
		$declared[$control] = $floor;
		$this->posture->store->appConfig->setValueString(
			HardeningPolicy::APP_ID,
			HardeningPolicy::FLOORS_KEY,
			(string)json_encode($declared)
		);
	}//end storeFloor()

	/**
	 * Reduce an origin to its scheme, host and port.
	 *
	 * A path, a query or a fragment is a sign the administrator pasted a page
	 * rather than an origin, and a browser never sends one in `Origin`. Refusing
	 * it is kinder than storing a list entry that can never match.
	 *
	 * @param string $origin The entry as it was written.
	 *
	 * @return string The normalised origin, or an empty string when the entry was blank.
	 *
	 * @throws InvalidArgumentException When the entry is not a bare origin.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	public static function normaliseOrigin(string $origin): string {
		$trimmed = strtolower(trim($origin));
		if ($trimmed === '') {
			return '';
		}

		$parts = self::originParts(origin: $trimmed);

		$normalised = ($parts['scheme'] . '://' . $parts['host']);
		if (isset($parts['port']) === true) {
			$normalised .= (':' . $parts['port']);
		}

		return $normalised;

	}//end normaliseOrigin()

	/**
	 * The parts of an origin that is an http(s) scheme and host with nothing else.
	 *
	 * @param string $origin The trimmed, lower-cased origin.
	 *
	 * @return array<string, int|string> The parsed parts.
	 *
	 * @throws InvalidArgumentException When it is not such an origin.
	 */
	private static function originParts(string $origin): array {
		$parts = parse_url($origin);
		if ($parts === false || isset($parts['scheme']) === false || isset($parts['host']) === false) {
			throw new InvalidArgumentException('An origin reads as https://example.nl, with no path.');
		}

		self::assertHttpWithoutExtras(parts: $parts);

		return $parts;
	}//end originParts()

	/**
	 * Refuses an origin that is not http(s) or that carries a path, query or credentials.
	 *
	 * @param array<string, int|string> $parts The parsed origin, with a scheme and a host.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not such an origin.
	 */
	private static function assertHttpWithoutExtras(array $parts): void {
		if (in_array($parts['scheme'], ['http', 'https'], true) === false) {
			throw new InvalidArgumentException('An origin is http or https.');
		}

		$extras = array_intersect_key($parts, array_flip(['path', 'query', 'fragment', 'user', 'pass']));
		if (array_filter($extras, static fn ($value): bool => ($value !== '' && $value !== null)) !== []) {
			throw new InvalidArgumentException('An origin carries no path, query or credentials.');
		}
	}//end assertHttpWithoutExtras()

	/**
	 * Write one audit row, whichever way the guard decided.
	 *
	 * Fails open on the write itself: a broken audit chain must not turn a
	 * refusal into a 500 that an administrator reads as "the control changed".
	 * The refusal has already happened by the time this runs.
	 *
	 * @param HardeningChange $change  The control and its value before and asked for.
	 * @param string|null     $refusal The refusal, or null when the change was made.
	 *
	 * @return void
	 */
	private function record(HardeningChange $change, ?string $refusal = null): void {
		$audit = new HardeningAuditChange(control: $change->control, before: $change->before, after: $change->after, refusal: ($refusal ?? ''));
		try {
			$this->posture->store->auditRecorder->recordHardeningChange(change: $audit, accepted: $refusal === null);
		} catch (Throwable $failure) {
			$this->posture->store->logger->error(
				'HardeningSettingsService: the audit entry for ' . $change->control . ' could not be written: ' . $failure->getMessage()
			);
		}

	}//end record()
}//end class
