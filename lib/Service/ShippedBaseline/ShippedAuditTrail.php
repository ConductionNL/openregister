<?php

/**
 * ShippedAuditTrail: what the shipped-configuration guard puts on the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

use OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The guard's acts on the hash-chained trail: resets, accepted conflicts and
 * authorization blocks taken from the app. Each act is one row, by the
 * signed-in user or else the system, and recording never throws: the act
 * already happened, so a trail that cannot be written is logged as an error.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class ShippedAuditTrail {

	/**
	 * The audit action a deliberate reset carries.
	 *
	 * @var string
	 */
	public const ACTION_RESET = 'configuration.baseline.reset';

	/**
	 * The audit action an accepted conflict carries.
	 *
	 * @var string
	 */
	public const ACTION_DECIDED = 'configuration.conflict.decided';

	/**
	 * Constructor.
	 *
	 * @param RowStoreInterface $audit   The hash-chained trail.
	 * @param IUserSession      $session Who is acting.
	 * @param LoggerInterface   $logger  Takes the error when a row cannot be written.
	 */
	public function __construct(
		private readonly RowStoreInterface $audit,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether someone is signed in, so an act has an actor.
	 *
	 * @return bool True when there is a signed-in user.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function hasActor(): bool {
		return $this->session->getUser() !== null;
	}//end hasActor()

	/**
	 * Put a reset on the trail: who, which schema, which part, from what, to what.
	 *
	 * @param string    $slug  The schema slug.
	 * @param PartReset $reset The part that was reset, from what and to what.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordPartReset(string $slug, PartReset $reset): void {
		$changed = ['schema' => $slug, 'path' => $reset->path, 'from' => $reset->from, 'to' => $reset->to];
		$this->record(action: self::ACTION_RESET, changed: $changed);
	}//end recordPartReset()

	/**
	 * Put an administrator's acceptance of a shipped definition on the trail: who, which part, from what, to what.
	 *
	 * @param string    $slug     The schema slug.
	 * @param PartReset $accepted The part, the instance's definition and the accepted shipped one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordAcceptedConflict(string $slug, PartReset $accepted): void {
		$changed = [
			'schema'   => $slug,
			'path'     => $accepted->path,
			'decision' => 'accepted-shipped',
			'from'     => $accepted->from,
			'to'       => $accepted->to,
		];
		$this->record(action: self::ACTION_DECIDED, changed: $changed);
	}//end recordAcceptedConflict()

	/**
	 * Record that each of these parts was taken from upstream.
	 *
	 * @param SchemaUpgrade         $upgrade The upgrade: the schema slug and the app.
	 * @param array<int, int|string> $paths   The parts taken from upstream.
	 * @param string                $via     What decided it, or empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordUpstream(SchemaUpgrade $upgrade, array $paths, string $via = ''): void {
		foreach ($paths as $path) {
			$this->recordDecision(upgrade: $upgrade, decision: new UpstreamDecision(path: (string)$path, via: $via));
		}
	}//end recordUpstream()

	/**
	 * Record, on the audit trail, the authorization blocks an upgrade took from the app because only the app changed them.
	 *
	 * An explicit decision is recorded with recordUpstream(); this is the other
	 * way a block changes under an instance, and who widened access is what
	 * the trail has to be able to answer. Roots already on the trail (replaced
	 * locally, or an administrator's decision) are not recorded twice.
	 *
	 * @param SchemaUpgradeRun     $run    The upgrade in progress.
	 * @param array<string, mixed> $result The merge result: `applied` and `replacedLocal`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function recordAppliedAuthorization(SchemaUpgradeRun $run, array $result): void {
		$recorded = array_merge($result['replacedLocal'], $run->options->decisions);
		foreach (self::authorizationRoots(applied: $result['applied']) as $root) {
			if (in_array($root, $recorded, true) === false) {
				$this->recordDecision(upgrade: $run->upgrade, decision: new UpstreamDecision(path: $root, kind: 'applied-shipped'));
			}
		}
	}//end recordAppliedAuthorization()

	/**
	 * The authorization block roots (schema or property level) the applied paths fall under.
	 *
	 * @param array<int, string> $applied The paths the merge took from upstream.
	 *
	 * @return array<int, string> Each root once, in first-seen order.
	 */
	private static function authorizationRoots(array $applied): array {
		$roots   = [];
		$sep     = preg_quote(DescriptorParts::SEPARATOR, '/');
		$pattern = '/^(authorization|properties'.$sep.'[^'.$sep.']+'.$sep.'authorization)(?:'.$sep.'|$)/';
		foreach ($applied as $path) {
			if (preg_match($pattern, (string) $path, $matches) === 1) {
				$roots[$matches[1]] = true;
			}
		}

		return array_map('strval', array_keys($roots));
	}//end authorizationRoots()

	/**
	 * Record that a conflicting part was taken from upstream.
	 *
	 * @param SchemaUpgrade    $upgrade  The upgrade: the schema slug and the app.
	 * @param UpstreamDecision $decision The part, the kind of decision and what decided it.
	 *
	 * @return void
	 */
	private function recordDecision(SchemaUpgrade $upgrade, UpstreamDecision $decision): void {
		$changed = [
			'schema'   => $upgrade->slug,
			'path'     => $decision->path,
			'app'      => $upgrade->incoming->app,
			'decision' => $decision->kind,
		];
		if ($decision->via !== '') {
			$changed['via'] = $decision->via;
		}

		$this->record(action: self::ACTION_DECIDED, changed: $changed);
	}//end recordDecision()

	/**
	 * One row on the trail. Never throws.
	 *
	 * @param string               $action  The action.
	 * @param array<string, mixed> $changed What changed.
	 *
	 * @return void
	 */
	private function record(string $action, array $changed): void {
		try {
			$this->audit->insertAuditTrails(entries: [(new ShippedAuditRow(user: $this->session->getUser()))->of(action: $action, changed: $changed)]);
		} catch (Throwable $e) {
			$this->logger->error(
				'[ShippedConfigurationGuard] the act happened but was not recorded: '.$e->getMessage()
			);
		}
	}//end record()
}//end class
