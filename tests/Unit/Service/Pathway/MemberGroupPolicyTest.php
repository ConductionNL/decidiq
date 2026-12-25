<?php

/**
 * Unit tests for MemberGroupPolicy: which mapped groups member provisioning may touch.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Pathway
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\OnboardingProvisioningService;
use OCA\Decidiq\Service\Pathway\MemberGroupPolicy;
use OCA\Decidiq\Service\Pathway\PathwayResult;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MemberGroupPolicy.
 *
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-006-griffie-confirmed-account-linkage-and-role-based-provisioning
 */
#[CoversClass(\OCA\Decidiq\Service\Pathway\MemberGroupPolicy::class)]
#[UsesClass(\OCA\Decidiq\Service\Pathway\PathwayResult::class)]
class MemberGroupPolicyTest extends TestCase {

	/**
	 * The register store.
	 *
	 * @var RegisterObjectStore&MockObject
	 */
	private RegisterObjectStore&MockObject $store;

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store     = $this->createMock(RegisterObjectStore::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
	}//end setUp()

	/**
	 * A policy whose allowed-groups setting reads the given value.
	 *
	 * @param string $allowed The raw setting.
	 *
	 * @return MemberGroupPolicy
	 */
	private function policyAllowing(string $allowed): MemberGroupPolicy {
		$this->appConfig->method('getValueString')
			->with('decidiq', OnboardingProvisioningService::ALLOWED_GROUPS_KEY, '')
			->willReturn($allowed);

		return new MemberGroupPolicy(store: $this->store, appConfig: $this->appConfig);
	}//end policyAllowing()

	/**
	 * Without app config nothing is allowed.
	 *
	 * @return void
	 */
	public function testAllowedGroupsWithoutAppConfigIsEmpty(): void {
		$policy = new MemberGroupPolicy(store: $this->store);

		$this->assertSame([], $policy->allowedGroups());
	}//end testAllowedGroupsWithoutAppConfigIsEmpty()

	/**
	 * The setting is trimmed, deduplicated and stripped of protected groups.
	 *
	 * @return void
	 */
	public function testAllowedGroupsCleansTheSetting(): void {
		$policy = $this->policyAllowing(' raad , ,Admin,raad,commissie,admin ');

		$this->assertSame(['raad', 'commissie'], $policy->allowedGroups());
	}//end testAllowedGroupsCleansTheSetting()

	/**
	 * All allowed groups yield no refusal.
	 *
	 * @return void
	 */
	public function testRefuseNotAllowedReturnsNullWhenAllAllowed(): void {
		$policy = $this->policyAllowing('raad,commissie');

		$this->assertNull($policy->refuseNotAllowed(['raad', 'commissie'], 'assigned'));
	}//end testRefuseNotAllowedReturnsNullWhenAllAllowed()

	/**
	 * Groups not allowed are named once each in a refused result.
	 *
	 * @return void
	 */
	public function testRefuseNotAllowedNamesTheRefusedGroups(): void {
		$policy = $this->policyAllowing('raad');

		$result = $policy->refuseNotAllowed(['raad', 'admin', 'fractie', 'admin'], 'revoked');

		$this->assertInstanceOf(PathwayResult::class, $result);
		$this->assertSame(PathwayResult::REFUSED, $result->outcome);
		$this->assertSame(
			'These groups are not allowed for member provisioning: admin, fractie.'
			. ' An administrator lists the allowed groups in the Decidiq admin settings. No group was revoked.',
			$result->message
		);
	}//end testRefuseNotAllowedNamesTheRefusedGroups()

	/**
	 * An empty body id reads nothing.
	 *
	 * @return void
	 */
	public function testMappedGroupsWithoutBodyIdIsEmpty(): void {
		$this->store->expects($this->never())->method('find');
		$policy = new MemberGroupPolicy(store: $this->store);

		$this->assertSame([], $policy->mappedGroups(''));
	}//end testMappedGroupsWithoutBodyIdIsEmpty()

	/**
	 * A missing body or a non-array mapping maps nothing.
	 *
	 * @return void
	 */
	public function testMappedGroupsWithoutMapping(): void {
		$this->store->method('find')->willReturnOnConsecutiveCalls(null, ['memberGroups' => 'raad']);
		$policy = new MemberGroupPolicy(store: $this->store);

		$this->assertSame([], $policy->mappedGroups('b1'));
		$this->assertSame([], $policy->mappedGroups('b1'));
	}//end testMappedGroupsWithoutMapping()

	/**
	 * The mapping is cleaned: bad roles and values skipped, names trimmed and unique.
	 *
	 * @return void
	 */
	public function testMappedGroupsCleansTheMapping(): void {
		$this->store->expects($this->once())
			->method('find')
			->with('governance-body', 'b1')
			->willReturn(
				[
					'memberGroups' => [
						'member' => [' raad ', 'raad', '', 3, 'fractie'],
						'chair'  => 'voorzitter',
						0        => ['numeric-role'],
						'clerk'  => ['  '],
					],
				]
			);
		$policy = new MemberGroupPolicy(store: $this->store);

		$this->assertSame(['member' => ['raad', 'fractie']], $policy->mappedGroups('b1'));
	}//end testMappedGroupsCleansTheMapping()

	/**
	 * Every mapped group across roles, once.
	 *
	 * @return void
	 */
	public function testAllMappedGroups(): void {
		$this->store->method('find')->willReturn(
			['memberGroups' => ['member' => ['raad', 'fractie'], 'chair' => ['raad', 'presidium']]]
		);
		$policy = new MemberGroupPolicy(store: $this->store);

		$this->assertSame(['raad', 'fractie', 'presidium'], $policy->allMappedGroups('b1'));
	}//end testAllMappedGroups()

}//end class
