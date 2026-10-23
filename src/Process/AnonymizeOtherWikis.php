<?php

namespace BlueSpice\Privacy\Process;

use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceManager;
use MediaWiki\Logger\LoggerFactory;
use MWStake\MediaWiki\Component\ProcessManager\IProcessStep;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * ProcessManager step. The `user` table is shared in a farm, but actors, user pages and
 * mention indexes are per wiki. This runs the anonymization of that wiki-local data in every
 * wiki of the farm except the one in which the anonymization was started.
 */
class AnonymizeOtherWikis implements IProcessStep {

	private const SCRIPT_TIMEOUT_SECONDS = 1800;

	private readonly LoggerInterface $logger;

	/**
	 * Arguments are serialized when queued, so only plain values are accepted
	 *
	 * @param InstanceManager $instanceManager
	 * @param string $oldUsername
	 * @param string $newUsername
	 * @param string $originPath Path of the instance the anonymization was started in, '' for the root wiki
	 */
	public function __construct(
		private readonly InstanceManager $instanceManager,
		private readonly string $oldUsername,
		private readonly string $newUsername,
		private readonly string $originPath
	) {
		$this->logger = LoggerFactory::getInstance( 'BlueSpicePrivacy' );
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $data = [] ): array {
		$failed = [];
		foreach ( $this->getTargets() as $name => $sfrArgs ) {
			$process = new Process( array_merge(
				[
					$GLOBALS['wgPhpCli'] ?? PHP_BINARY,
					$GLOBALS['IP'] . '/maintenance/run.php',
					dirname( __DIR__, 2 ) . '/maintenance/anonymizeInstanceUser.php',
					'--old=' . $this->oldUsername,
					'--new=' . $this->newUsername,
				],
				$sfrArgs
			) );
			$process->setTimeout( self::SCRIPT_TIMEOUT_SECONDS );
			$process->run();

			if ( !$process->isSuccessful() ) {
				$this->logger->error( 'Anonymization failed in wiki {wiki}: {output}', [
					'wiki' => $name,
					'output' => trim( $process->getErrorOutput() . "\n" . $process->getOutput() )
				] );
				$failed[] = $name;
			}
		}

		if ( $failed ) {
			throw new RuntimeException( 'Anonymization failed in: ' . implode( ', ', $failed ) );
		}
		return $data ?? [];
	}

	/**
	 * @return array<string,string[]> Wiki name => extra arguments for the script
	 */
	private function getTargets(): array {
		$targets = [];
		if ( $this->originPath !== '' ) {
			$targets['root'] = [];
		}
		$store = $this->instanceManager->getStore();
		foreach ( $store->getInstanceIds() as $id ) {
			$instance = $store->getInstanceById( $id );
			if ( !$instance || $instance->getStatus() !== InstanceEntity::STATUS_READY ) {
				continue;
			}
			if ( $instance->getPath() === $this->originPath ) {
				continue;
			}
			$targets[$instance->getPath()] = [ '--sfr=' . $instance->getId() ];
		}
		return $targets;
	}
}
