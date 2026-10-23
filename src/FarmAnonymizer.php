<?php

namespace BlueSpice\Privacy;

use BlueSpice\Privacy\Process\AnonymizeOtherWikis;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;
use MWStake\MediaWiki\Component\ProcessManager\ManagedProcess;
use MWStake\MediaWiki\Component\ProcessManager\ProcessManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Wiki-local data (actor, user pages, mentions) lives in each farm wiki's own database,
 * while the `user` table is shared. After the current wiki is anonymized, the remaining
 * wikis of the farm are processed in the background by the process manager, which has the
 * environment that maintenance scripts need (a web request does not).
 */
class FarmAnonymizer {

	private const PROCESS_TIMEOUT_SECONDS = 6 * 3600;

	/**
	 * @param ProcessManager $processManager
	 * @param LoggerInterface $logger
	 */
	public function __construct(
		private readonly ProcessManager $processManager,
		private readonly LoggerInterface $logger
	) {
	}

	/**
	 * @param MediaWikiServices $services
	 * @return static|null Null if this is not a farm
	 */
	public static function newFromServices( MediaWikiServices $services ): ?static {
		if ( !defined( 'FARMER_IS_ROOT_WIKI_CALL' ) || !$services->hasService( 'BlueSpiceWikiFarm.InstanceManager' ) ) {
			return null;
		}
		return new static(
			$services->getService( 'ProcessManager' ),
			LoggerFactory::getInstance( 'BlueSpicePrivacy' )
		);
	}

	/**
	 * @param string $oldUsername
	 * @param string $newUsername
	 * @return bool False if it could not be queued, which is logged
	 */
	public function queue( string $oldUsername, string $newUsername ): bool {
		$origin = FARMER_IS_ROOT_WIKI_CALL ? '' : FARMER_CALLED_INSTANCE;
		$process = new ManagedProcess( [
			'anonymize-other-wikis' => [
				'class' => AnonymizeOtherWikis::class,
				'services' => [ 'BlueSpiceWikiFarm.InstanceManager' ],
				'args' => [
					$oldUsername,
					$newUsername,
					$origin
				],
			],
		], self::PROCESS_TIMEOUT_SECONDS );

		try {
			$this->processManager->startProcess( $process );
		} catch ( Throwable $ex ) {
			$this->logger->error( 'Could not queue anonymization of other wikis: {error}', [
				'error' => $ex->getMessage()
			] );
			return false;
		}
		return true;
	}
}
