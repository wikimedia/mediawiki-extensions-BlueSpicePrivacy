<?php

use BlueSpice\Privacy\Handler\Anonymize;
use MediaWiki\Maintenance\Maintenance;

require_once dirname( __DIR__, 3 ) . '/maintenance/Maintenance.php';

/**
 * Anonymizes wiki-local data (actor, user page) of a user whose shared `user`
 * record was already renamed. Intended to be run per wiki farm instance, e.g.
 * php anonymizeInstanceUser.php --old=OldName --new=Anon123 --sfr=Instance
 */
class AnonymizeInstanceUser extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->addOption( 'old', 'Old username', true, true );
		$this->addOption( 'new', 'New username', true, true );
		$this->requireExtension( 'BlueSpicePrivacy' );
	}

	public function execute() {
		$dbw = $this->getServiceContainer()->getDBLoadBalancer()->getConnection( DB_PRIMARY );
		$handler = ( new Anonymize( $dbw ) )->setSkipUserTable();
		$status = $handler->anonymize( $this->getOption( 'old' ), $this->getOption( 'new' ) );
		if ( !$status->isOK() ) {
			$this->fatalError( $status->getWikiText() );
		}
		$this->output( "Done\n" );
	}
}

$maintClass = AnonymizeInstanceUser::class;
require_once RUN_MAINTENANCE_IF_MAIN;
