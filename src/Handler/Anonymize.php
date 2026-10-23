<?php

namespace BlueSpice\Privacy\Handler;

use BlueSpice\Privacy\IPrivacyHandler;
use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use Wikimedia\Rdbms\IDatabase;

class Anonymize implements IPrivacyHandler {
	/**
	 * @var array
	 */
	protected $tableMap = [
		'user' => 'user_name',
		'actor' => 'actor_name',
	];

	/**
	 * @var IDatabase
	 */
	protected $db;

	/**
	 * @var bool
	 */
	protected $skipUserTable = false;

	/**
	 * @var int
	 */
	protected $oldActorId = 0;

	/**
	 * @var User
	 */
	protected $oldUser;

	/**
	 * Kept as string, as the User object may get reloaded with the new name after renaming
	 * @var string
	 */
	protected $oldUsername;

	/** @var MediaWikiServices */
	protected $services = null;

	/** @var TitleFactory */
	protected $titleFactory;

	/**
	 * @param IDatabase $db
	 */
	public function __construct( IDatabase $db ) {
		$this->db = $db;
		$this->services = MediaWikiServices::getInstance();
		$this->titleFactory = $this->services->getTitleFactory();
	}

	/**
	 * Use when the `user` table is shared and was already updated by another wiki
	 * (farm instances): only wiki-local data (actor, user page) is processed
	 *
	 * @param bool $skip
	 * @return static
	 */
	public function setSkipUserTable( bool $skip = true ) {
		$this->skipUserTable = $skip;
		return $this;
	}

	/**
	 * @param string $oldUsername
	 * @param string $newUsername
	 * @return Status
	 */
	public function anonymize( $oldUsername, $newUsername ) {
		$userFactory = $this->services->getUserFactory();
		$this->oldUser = $userFactory->newFromName( $oldUsername );
		$this->oldUsername = $this->oldUser->getName();
		$this->oldActorId = (int)$this->db->selectField(
			'actor', 'actor_id', [ 'actor_name' => $this->oldUsername ], __METHOD__
		);

		$this->updateTables( $newUsername );
		$this->deleteMentions( $newUsername );
		$moveStatus = $this->moveUserPage( $newUsername );
		if ( !$moveStatus->isOK() ) {
			return $moveStatus;
		}
		if ( $this->skipUserTable ) {
			return Status::newGood();
		}
		$this->removeSensitivePreferences( $newUsername );

		$newUser = $userFactory->newFromName( $newUsername );
		$newUser->saveSettings();

		if ( $this->getContext()->getUser()->getName() === $oldUsername ) {
			// If user runs the anonymization directly,
			// change its User object in the context
			$this->getContext()->setUser( $newUser );
		}
		return Status::newGood();
	}

	/**
	 * @param string $newUsername
	 */
	protected function updateTables( $newUsername ) {
		if ( !$this->skipUserTable ) {
			$this->updateUserData( $newUsername );
		}
		foreach ( $this->tableMap as $table => $field ) {
			if ( $table === 'user' && $this->skipUserTable ) {
				continue;
			}
			$this->db->update(
				$table,
				[ $field => $newUsername ],
				[ $field => $this->oldUsername ],
				__METHOD__
			);
		}
	}

	/**
	 * @param string $newUsername
	 */
	private function updateUserData( $newUsername ) {
		$res = $this->db->select(
			'bs_privacy_request',
			[ 'pr_id', 'pr_data', 'pr_module' ],
			[ 'pr_user' => $this->oldUser->getId(), 'pr_open' => 1 ],
			__METHOD__
		);
		foreach ( $res as $row ) {
			// existing open privacy requests for this user need to be updated
			$data = unserialize( $row->pr_data );
			if ( $row->pr_module === "deletion" ) {
				$data['username'] = $newUsername;
			}
			if ( $row->pr_module === "anonymization" ) {
				$data['oldUsername'] = $newUsername;
			}
			// Clear realname
			$this->db->update(
				'bs_privacy_request',
				[ 'pr_data' => serialize( $data ) ],
				[ 'pr_id' => $row->pr_id ],
				__METHOD__
			);
		}

		// Clear realname and email
		$this->db->update(
			'user',
			[
				'user_real_name' => '',
				'user_email' => '',
				'user_email_authenticated' => null,
				'user_email_token' => null,
				'user_email_token_expires' => null,
			],
			[ 'user_name' => $this->oldUsername ],
			__METHOD__
		);
	}

	/**
	 * Remove the index of pages mentioning the user (AtMentions).
	 * The user is looked up by the new name, as the old one no longer resolves
	 * once the (possibly shared) user table was updated.
	 *
	 * @param string $newUsername
	 */
	protected function deleteMentions( $newUsername ) {
		if ( !$this->db->tableExists( 'user_mentions', __METHOD__ ) ) {
			return;
		}
		$userId = $this->services->getUserFactory()->newFromName( $newUsername )->getId();
		if ( !$userId ) {
			return;
		}
		$this->db->delete( 'user_mentions', [ 'um_user' => $userId ], __METHOD__ );
	}

	/**
	 * @param string $newUsername
	 * @return Status
	 */
	protected function moveUserPage( $newUsername ) {
		$oldUserPage = $this->titleFactory->makeTitle( NS_USER, $this->oldUsername );
		$newUserPage = $this->titleFactory->makeTitle( NS_USER, $newUsername );
		if ( $oldUserPage->exists() ) {
			$movePage = $this->services->getMovePageFactory()->newMovePage( $oldUserPage, $newUserPage );
			$moveStatus = $movePage->move(
				User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] ),
				'',
				false
			);
			if ( !$moveStatus->isOK() ) {
				return Status::wrap( $moveStatus );
			}

			// Delete traces from old to new userpage
			$this->db->delete(
				'logging',
				[
					'log_action' => 'move',
					'log_actor' => $this->oldActorId,
					'log_namespace' => NS_USER,
					'log_title' => $oldUserPage->getDBkey()
				],
				__METHOD__
			);
		}
		return Status::newGood();
	}

	/**
	 * @param string $username
	 */
	private function removeSensitivePreferences( $username ) {
		$user = $this->services->getUserFactory()->newFromName( $username );
		if ( $user->getId() === 0 ) {
			// sanity
			return;
		}
		// We try to remove as little as possible,
		// add additional properties if need arises
		$toRemove = [
			'gender'
		];

		foreach ( $toRemove as $property ) {
			$this->db->delete(
				'user_properties',
				[
					'up_property' => $property,
					'up_user' => $user->getId()
				],
				__METHOD__
			);
		}
	}

	/**
	 * @param User $userToDelete
	 * @param User $deletedUser
	 * @return Status
	 */
	public function delete( User $userToDelete, User $deletedUser ) {
		// Handled in another handler
		return Status::newGood();
	}

	/**
	 * @param array $types
	 * @param string $format
	 * @param User $user
	 * @return Status
	 */
	public function exportData( array $types, $format, User $user ) {
		// Handled in another handler
		return Status::newGood( [] );
	}

	/**
	 * Ideally, this should be injected, but that would require
	 * changes in many handlers
	 *
	 * @return RequestContext
	 */
	private function getContext() {
		return RequestContext::getMain();
	}
}
