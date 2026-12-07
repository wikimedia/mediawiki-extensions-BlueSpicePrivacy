<?php

namespace BlueSpice\Privacy\Hook;

use BlueSpice\Privacy\CookieConsentProvider\Base as CookieConsentProvider;

interface BlueSpicePrivacyCookieConsentProviderGetGroupsHook {

	/**
	 * Allows adding or modifying cookie consent groups at runtime
	 *
	 * @param CookieConsentProvider $provider
	 * @param array &$groups
	 * @return void
	 */
	public function onBlueSpicePrivacyCookieConsentProviderGetGroups( $provider, array &$groups ): void;
}
