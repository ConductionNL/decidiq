<?php

/**
 * Unit tests for VoterTokenSecret: the HMAC secret behind voter and delegator tokens.
 *
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VoterTokenSecret;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\Decidiq\Service\VoterTokenSecret::class)]
class VoterTokenSecretTest extends TestCase {

	/**
	 * A secret over an app config holding $stored.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return VoterTokenSecret The secret.
	 */
	private function secret(IAppConfig $config): VoterTokenSecret {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(IAppConfig::class)->willReturn($config);
		return new VoterTokenSecret($container);
	}//end secret()

	public function testAStoredSecretSignsTheDelegatorToken(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('decidiq', 'voter_token_secret', '')->willReturn('s3cret');
		$config->expects($this->never())->method('setValueString');

		$this->assertSame(hash_hmac('sha256', 'p-1:proxy:r-1', 's3cret'), $this->secret($config)->delegatorToken('p-1', 'r-1'));
		$this->assertNotSame($this->secret($config)->voterToken('p-1', 'r-1'), $this->secret($config)->delegatorToken('p-1', 'r-1'));
	}//end testAStoredSecretSignsTheDelegatorToken()

	public function testAMissingSecretIsMintedAndStoredAsSensitive(): void {
		$stored = null;
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$config->expects($this->once())->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false) use (&$stored): bool {
				TestCase::assertSame(['decidiq', 'voter_token_secret', true], [$app, $key, $sensitive]);
				$stored = $value;
				return true;
			}
		);

		$value = $this->secret($config)->value();

		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $value);
		$this->assertSame($stored, $value);
	}//end testAMissingSecretIsMintedAndStoredAsSensitive()
}//end class
