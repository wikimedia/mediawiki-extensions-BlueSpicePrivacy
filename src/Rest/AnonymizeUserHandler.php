<?php

namespace BlueSpice\Privacy\Rest;

use BlueSpice\Privacy\Module\Anonymization;
use BlueSpice\Privacy\ModuleRegistry;
use MediaWiki\Rest\HttpException;
use MediaWiki\Rest\LocalizedHttpException;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use Wikimedia\ParamValidator\ParamValidator;

class AnonymizeUserHandler extends SimpleHandler {

	/**
	 * @param ModuleRegistry $moduleRegistry
	 */
	public function __construct( private readonly ModuleRegistry $moduleRegistry ) {
	}

	/**
	 * @return true
	 */
	public function needsWriteAccess() {
		return true;
	}

	/**
	 * @return Response
	 * @throws HttpException
	 */
	public function execute() {
		$authority = $this->getAuthority();
		if ( !$authority->isAllowed( 'bs-privacy-admin' ) ) {
			throw new HttpException( 'Permission denied', 403 );
		}

		$module = $this->moduleRegistry->getModuleByKey( 'anonymization' );
		if ( !$module instanceof Anonymization ) {
			throw new HttpException( 'Anonymization module not available', 500 );
		}
		$module->setUser( $authority->getUser() );

		$status = $module->anonymizeUserByAdmin( $this->getValidatedBody()['username'] );
		if ( !$status->isOK() ) {
			throw new LocalizedHttpException( $status->getMessages( 'error' )[0], 400 );
		}

		return $this->getResponseFactory()->createJson( [
			'success' => true,
			'username' => $status->getValue()['username']
		] );
	}

	/**
	 * @return array[]
	 */
	public function getBodyParamSettings(): array {
		return [
			'username' => [
				self::PARAM_SOURCE => 'body',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => true
			]
		];
	}
}
