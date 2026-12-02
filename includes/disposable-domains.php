<?php
/**
 * Built-in lists of email domains that are blocked at registration when
 * "Block disposable and SMS-gateway email addresses" is on.
 *
 * Privacy relay services that real shoppers use (Apple Hide My Email, DuckDuckGo, SimpleLogin, Firefox Relay)
 * are deliberately NOT listed.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Throwaway inbox services.
 *
 * @return string[]
 */
function wprbs_disposable_domains() {
	$domains = array(
		'10minutemail.com',
		'10minutemail.net',
		'20minutemail.com',
		'burnermail.io',
		'byom.de',
		'discard.email',
		'dispostable.com',
		'emailondeck.com',
		'fakeinbox.com',
		'getairmail.com',
		'getnada.com',
		'nada.email',
		'grr.la',
		'guerrillamail.biz',
		'guerrillamail.com',
		'guerrillamail.de',
		'guerrillamail.info',
		'guerrillamail.net',
		'guerrillamail.org',
		'guerrillamailblock.com',
		'sharklasers.com',
		'spam4.me',
		'inboxkitten.com',
		'mail.tm',
		'mailcatch.com',
		'maildrop.cc',
		'mailinator.com',
		'mailinator.net',
		'mailinator2.com',
		'mailnesia.com',
		'mailpoof.com',
		'mintemail.com',
		'moakt.com',
		'mohmal.com',
		'mytemp.email',
		'spambox.us',
		'spamgourmet.com',
		'tempail.com',
		'tempmail.com',
		'tempmail.net',
		'temp-mail.io',
		'temp-mail.org',
		'tempmailo.com',
		'tempr.email',
		'throwawaymail.com',
		'trashmail.com',
		'trashmail.de',
		'trashmail.net',
		'yopmail.com',
		'yopmail.fr',
		'yopmail.net',
		'mailsac.com',
		'emailfake.com',
		'fakemail.net',
		'tmpmail.org',
		'tmpmail.net',
		'minuteinbox.com',
		'luxusmail.org',
	);

	/**
	 * Filters the built-in list of blocked disposable and SMS-gateway email domains.
	 *
	 * @since 2.0.0
	 * @param string[] $domains Domains; subdomains are blocked too.
	 */
	return apply_filters( 'wprbs_disposable_domains', array_merge( $domains, wprbs_sms_gateway_domains() ) );
}

/**
 * Mobile-carrier email-to-SMS gateways. Bots register accounts with these addresses so that the store's
 * "new account" email lands as a text message on someone's phone (email/SMS bombing).
 *
 * @return string[]
 */
function wprbs_sms_gateway_domains() {
	return array(
		// United States.
		'txt.att.net',
		'mms.att.net',
		'vtext.com',
		'vzwpix.com',
		'tmomail.net',
		'messaging.sprintpcs.com',
		'pm.sprint.com',
		'sms.myboostmobile.com',
		'myboostmobile.com',
		'mymetropcs.com',
		'sms.cricketwireless.net',
		'mms.cricketwireless.net',
		'email.uscc.net',
		'mms.uscc.net',
		'text.republicwireless.com',
		'msg.fi.google.com',
		'vmobl.com',
		'vmpix.com',
		'mmst5.tracfone.com',
		'message.ting.com',
		'mailmymobile.net',
		// Canada.
		'txt.bell.ca',
		'pcs.rogers.com',
		'msg.telus.com',
		'fido.ca',
		'text.mtsmobility.com',
		'vmobile.ca',
	);
}
