<?php

namespace BlueSpice\Privacy\Hook\LoadExtensionSchemaUpdates;

use BlueSpice\Hook\LoadExtensionSchemaUpdates;
use PopulatePrivacyRequestActor;

class AddPrivacyRequestTable extends LoadExtensionSchemaUpdates {
	protected function doProcess() {
		$dbType = $this->updater->getDB()->getType();
		$dir = $this->getExtensionPath() . '/maintenance/db';

		$this->updater->addExtensionTable(
			'bs_privacy_request',
			"$dir/sql/$dbType/bs_privacy_request-generated.sql"
		);
		$this->updater->addExtensionField(
			'bs_privacy_request',
			'pr_actor',
			"$dir/sql/$dbType/bs_privacy_request_actor_patch-generated.sql"
		);
		$this->updater->addPostDatabaseUpdateMaintenance( PopulatePrivacyRequestActor::class );
	}

	/**
	 * @return string
	 */
	protected function getExtensionPath() {
		return dirname( dirname( dirname( __DIR__ ) ) );
	}
}
