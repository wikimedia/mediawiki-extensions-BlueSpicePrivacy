<?php

namespace BlueSpice\Privacy\Tests\Integration\Module;

use BlueSpice\Privacy\Module\Anonymization;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Language\Language;
use MediaWiki\Permissions\GroupPermissionsLookup;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\SpecialPage\SpecialPageFactory;
use MediaWiki\User\User;
use MediaWiki\User\UserFactory;
use MediaWikiIntegrationTestCase;
use MWStake\MediaWiki\Component\Events\Notifier;
use Wikimedia\Rdbms\ILoadBalancer;

/**
 * @covers \BlueSpice\Privacy\Module\Anonymization::anonymizeUserByAdmin
 */
class AnonymizationTest extends MediaWikiIntegrationTestCase {

	/**
	 * @param bool $isAdmin
	 * @param User|null $target
	 * @return Anonymization
	 */
	private function makeModule( bool $isAdmin, ?User $target ): Anonymization {
		$admin = $this->createMock( User::class );
		$admin->method( 'isRegistered' )->willReturn( true );
		$admin->method( 'getName' )->willReturn( 'Admin' );

		$permissionManager = $this->createMock( PermissionManager::class );
		$permissionManager->method( 'userHasRight' )->willReturn( $isAdmin );

		$userFactory = $this->createMock( UserFactory::class );
		$userFactory->method( 'newFromName' )->willReturn( $target );

		$module = new Anonymization(
			$this->createMock( ILoadBalancer::class ),
			$this->createMock( Notifier::class ),
			$permissionManager,
			$this->createMock( ConfigFactory::class ),
			$userFactory,
			$this->createMock( Language::class ),
			$this->createMock( SpecialPageFactory::class ),
			$this->createMock( GroupPermissionsLookup::class )
		);
		$module->setUser( $admin );
		return $module;
	}

	/**
	 * @param string $name
	 * @param bool $registered
	 * @param bool $system
	 * @return User
	 */
	private function makeTarget( string $name, bool $registered, bool $system ): User {
		$user = $this->createMock( User::class );
		$user->method( 'getName' )->willReturn( $name );
		$user->method( 'isRegistered' )->willReturn( $registered );
		$user->method( 'isSystemUser' )->willReturn( $system );
		return $user;
	}

	/**
	 * @param bool $isAdmin
	 * @param array|null $targetSpec [ name, registered, system ], null for unknown user
	 * @param string $expectedMessage
	 * @dataProvider provideRejections
	 */
	public function testRejections( bool $isAdmin, ?array $targetSpec, string $expectedMessage ) {
		$target = $targetSpec ? $this->makeTarget( ...$targetSpec ) : null;
		$status = $this->makeModule( $isAdmin, $target )->anonymizeUserByAdmin( 'Someone' );

		$this->assertFalse( $status->isOK() );
		$this->assertSame( $expectedMessage, $status->getMessage()->getKey() );
	}

	/**
	 * @return array
	 */
	public static function provideRejections(): array {
		return [
			'no permission' => [ false, [ 'Someone', true, false ], 'bs-privacy-admin-access-denied' ],
			'unknown user' => [ true, null, 'bs-privacy-anonymize-user-not-found' ],
			'not registered' => [ true, [ 'Ghost', false, false ], 'bs-privacy-anonymize-user-not-found' ],
			'self' => [ true, [ 'Admin', true, false ], 'bs-privacy-anonymize-user-self' ],
			'system user' => [ true, [ 'Maintenance script', true, true ], 'bs-privacy-anonymize-user-system' ],
			'already anonymized' => [
				true, [ 'Anon1234', true, false ], 'bs-privacy-anonymize-user-already-anonymized'
			],
		];
	}
}
